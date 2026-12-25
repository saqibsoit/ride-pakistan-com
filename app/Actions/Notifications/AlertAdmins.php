<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Enums\PaymentMethod;
use App\Enums\PaymentProvider;
use App\Enums\UserRole;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Slots\SlotResource;
use App\Filament\Resources\VoucherOrders\VoucherOrderResource;
use App\Models\Booking;
use App\Models\Order;
use App\Models\OrderBalance;
use App\Models\Payment;
use App\Models\Slot;
use App\Models\User;
use App\Models\VoucherOrder;
use App\Notifications\AdminAlert;
use App\Support\Money;
use App\Support\Notifier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Emails every admin (not staff) about every payment and booking (decided
 * 2026-12-26): orders and gift vouchers paid, event balances, bookings made
 * with credits or by hand, cancellations, moves, refunds and payments that
 * need a person. Each is sent once per admin (Notifier's dedupe key).
 * Queued after commit, so a rolled-back change sends nothing.
 */
final class AlertAdmins
{
    public function __construct(private readonly Notifier $notifier) {}

    public function orderPaid(Order $order): void
    {
        $order->loadMissing(['user', 'product', 'rideEvent', 'bookings.slot', 'bookings.rider']);
        $amount = Money::format($order->amount_minor, $order->currency);
        $deposit = $order->takesDeposit();

        $this->send($order, 'paid', 'New paid booking', 'A booking is paid and confirmed. The customer has their confirmation email.', [
            ...$this->orderRows($order),
            ...$this->bookingRows($order->bookings),
            'Paid' => match ($order->payment_method) {
                PaymentMethod::Discounts => 'Covered by gift voucher or account credit',
                PaymentMethod::BankTransfer => $amount.($deposit ? ' deposit' : '').', by bank transfer (approved)',
                default => $amount.($deposit ? ' deposit' : '').', by card',
            },
            'Still to pay' => $deposit ? Money::format($order->balance_minor, $order->currency) : null,
        ], $this->orderUrl($order));
    }

    public function balancePaid(Order $order, OrderBalance $balance): void
    {
        $order->loadMissing(['user', 'product', 'rideEvent', 'bookings.slot', 'bookings.rider']);

        $this->send($balance, 'balance', 'Balance paid', 'The rest of an event booking has been paid.', [
            ...$this->orderRows($order),
            ...$this->bookingRows($order->bookings),
            'Paid' => Money::format($balance->amount_minor, $balance->currency).' balance, '.($balance->method?->getLabel() ?? 'method not recorded'),
        ], $this->orderUrl($order));
    }

    public function voucherPaid(VoucherOrder $order): void
    {
        $this->send($order, 'paid', 'Gift voucher sold', 'A gift voucher is paid for and issued.', [
            ...$this->voucherRows($order),
            'Paid' => Money::format($order->amount_minor, $order->currency).($order->payment_method === PaymentMethod::BankTransfer ? ', by bank transfer (approved)' : ', by card'),
        ], VoucherOrderResource::getUrl(panel: 'admin'));
    }

    /** A refund by bank transfer an admin recorded. $reference is the bank's. */
    public function voucherRefunded(VoucherOrder $order, int $amountMinor, string $reference, string $reason): void
    {
        $this->send($order, 'refunded.'.substr(sha1($reference), 0, 12), 'Refund recorded', 'Money has gone back to a gift voucher customer.', [
            ...$this->voucherRows($order),
            'Refunded' => Money::format($amountMinor, $order->currency).' (bank transfer)',
            'Reason' => $reason,
        ], VoucherOrderResource::getUrl(panel: 'admin'));
    }

    public function voucherNeedsReview(VoucherOrder $order, string $reason): void
    {
        $this->send($order, 'review.'.substr(sha1($reason), 0, 12), 'Gift voucher needs your attention', 'Please check this gift voucher purchase.', [
            ...$this->voucherRows($order),
            'Why' => $reason,
        ], VoucherOrderResource::getUrl(panel: 'admin'));
    }

    /**
     * Bookings made without a payment: with package credits, or added by an admin at no charge.
     *
     * @param  Collection<int, Booking>  $bookings
     */
    public function booked(Collection $bookings): void
    {
        $first = $bookings->first();

        if ($first === null) {
            return;
        }

        $this->send($first, 'booked', 'New booking', 'A session has been booked.', [
            ...$this->customerRows($first->user),
            ...$this->bookingRows($bookings),
            'Paid' => $first->usesCredit() ? $bookings->count().' package '.($bookings->count() === 1 ? 'credit' : 'credits') : 'No charge (added by an admin)',
        ], $this->slotUrl($first->slot));
    }

    public function cancelled(Booking $booking, User $actor, bool $creditReturned): void
    {
        $order = $booking->order;

        $this->send($booking, 'cancelled', 'Booking cancelled', 'A booking has been cancelled.', [
            ...($order !== null ? $this->orderRows($order) : $this->customerRows($booking->user)),
            ...$this->bookingRows(new Collection([$booking])),
            'Cancelled by' => $this->by($actor, $booking->user_id),
            'Credit' => $booking->usesCredit() ? ($creditReturned ? 'Returned to the package' : 'Not returned') : null,
        ], $order !== null ? $this->orderUrl($order) : $this->slotUrl($booking->slot));
    }

    /** A whole event booking; $refundMinor goes back, $byHand when an admin has to send (some of) it. */
    public function eventCancelled(Order $order, User $actor, int $refundMinor, bool $byHand): void
    {
        $order->loadMissing(['user', 'rideEvent', 'bookings.slot', 'bookings.rider']);

        $this->send($order, 'cancelled', 'Booking cancelled', $byHand ? 'An event booking has been cancelled. You need to send the refund yourself, then record it on the order.' : 'An event booking has been cancelled.', [
            ...$this->orderRows($order),
            ...$this->bookingRows($order->bookings),
            'Cancelled by' => $this->by($actor, $order->user_id),
            'Refund' => $refundMinor > 0 ? Money::format($refundMinor, $order->currency) : 'None',
        ], $this->orderUrl($order));
    }

    /**
     * @param  Collection<int, Booking>  $bookings  now in their new slot
     */
    public function moved(Collection $bookings, Slot $from, User $actor): void
    {
        $first = $bookings->first();

        if ($first === null) {
            return;
        }

        $this->send($first, 'moved.'.$first->calendar_sequence, 'Booking moved', 'A booking has moved to another date.', [
            ...($first->order !== null ? $this->orderRows($first->order) : $this->customerRows($first->user)),
            ...$this->bookingRows($bookings),
            'Moved from' => $this->when($from),
            'Moved by' => $this->by($actor, $first->user_id),
        ], $this->slotUrl($first->slot));
    }

    public function refunded(Payment $payment, Order $order, string $reason): void
    {
        $this->send($payment, 'refunded', 'Refund recorded', 'Money has gone back to a customer.', [
            ...$this->orderRows($order),
            'Refunded' => Money::format($payment->amount_minor, $payment->currency).' ('.($payment->provider === PaymentProvider::Stripe ? 'to the card' : $payment->provider->label()).')',
            'Reason' => $reason,
        ], $this->orderUrl($order));
    }

    public function needsReview(Order $order, string $reason): void
    {
        $this->send($order, 'review.'.substr(sha1($reason), 0, 12), 'Order needs your attention', 'Please check this order.', [
            ...$this->orderRows($order),
            'Why' => $reason,
        ], $this->orderUrl($order));
    }

    /**
     * @param  array<string, string|null>  $rows
     */
    private function send(Model $about, string $what, string $heading, string $intro, array $rows, string $url): void
    {
        $rows = array_filter($rows, fn (?string $value): bool => $value !== null && $value !== '');

        User::query()
            ->where('role', UserRole::Admin)
            ->whereNotNull('email')
            ->each(fn (User $admin) => $this->notifier->send(
                $admin,
                new AdminAlert($about, $heading, $intro, $rows, $url),
                Notifier::key(AdminAlert::type().'.'.$what, $about, $admin),
            ));
    }

    /**
     * @return array<string, string|null>
     */
    private function orderRows(Order $order): array
    {
        return [
            'Order' => $order->reference,
            'Booked' => $order->productName(),
            'Customer' => $order->contact_name ?? $order->user->name,
            'WhatsApp' => $order->contactWhatsApp(),
            'Email' => $order->user->email,
        ];
    }

    /**
     * @return array<string, string|null>
     */
    private function voucherRows(VoucherOrder $order): array
    {
        return [
            'Order' => $order->reference,
            'Booked' => $order->product_name ?? 'Gift voucher',
            'Customer' => $order->contact_name ?? $order->user->name,
            'WhatsApp' => $order->contact_whatsapp ?? $order->user->whatsapp_phone,
            'Email' => $order->user->email,
        ];
    }

    /**
     * @return array<string, string|null>
     */
    private function customerRows(User $user): array
    {
        return ['Customer' => $user->name, 'WhatsApp' => $user->whatsapp_phone, 'Email' => $user->email];
    }

    /**
     * @param  Collection<int, Booking>  $bookings
     * @return array<string, string|null>
     */
    private function bookingRows(Collection $bookings): array
    {
        if ($bookings->isEmpty()) {
            return ['Date (Pakistan time)' => 'No session chosen yet'];
        }

        $people = $bookings->map(fn (Booking $b): string => (string) $b->rider->name)->unique();

        return [
            'Date (Pakistan time)' => $bookings->map(fn (Booking $b): string => $this->when($b->slot))->unique()->implode('; '),
            'People' => $people->count().': '.$people->implode(', '),
        ];
    }

    private function when(Slot $slot): string
    {
        return $slot->ride_event_id !== null ? $slot->dateRangeLabel() : $slot->label();
    }

    private function by(User $actor, int $customerId): string
    {
        return $actor->id === $customerId ? 'The customer' : $actor->name.' (team)';
    }

    private function orderUrl(Order $order): string
    {
        return OrderResource::getUrl('view', ['record' => $order], panel: 'admin');
    }

    private function slotUrl(Slot $slot): string
    {
        return SlotResource::getUrl('view', ['record' => $slot], panel: 'admin');
    }
}
