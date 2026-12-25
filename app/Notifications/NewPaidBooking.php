<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Booking;
use App\Models\Order;
use App\Models\OrderBalance;
use App\Support\Events\EventBooking;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * To each admin: money came in without anyone on the team approving it
 * (decided 2026-12-26). A card payment, an order covered by gift voucher
 * or credit, or, with $balance, an event balance paid online.
 */
final class NewPaidBooking extends CustomerNotification
{
    public function __construct(public readonly Order $order, public readonly ?OrderBalance $balance = null)
    {
        parent::__construct();
    }

    public static function type(): string
    {
        return 'new_paid_booking';
    }

    public static function label(): string
    {
        return 'New paid booking (admins)';
    }

    public function subject(): Model
    {
        return $this->order;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $order = $this->order->loadMissing(['user', 'product', 'rideEvent', 'bookings.slot', 'bookings.rider']);
        $bookings = $order->bookings;

        return (new MailMessage)
            ->subject(($this->balance !== null ? 'Balance paid: ' : 'New paid booking: ').$order->productName().' ('.$order->reference.')')
            ->markdown('mail.new-paid-booking', [
                'order' => $order,
                'balance' => $this->balance,
                'dates' => $bookings->sortBy('slot.starts_at')
                    ->map(fn (Booking $b): string => $order->isEvent() ? $b->slot->dateRangeLabel() : $b->slot->label())
                    ->unique()->values()->all(),
                'people' => $bookings->map(fn (Booking $b): string => (string) $b->rider->name)->unique()->values()->all(),
                'event' => EventBooking::for($order),
                'orderUrl' => OrderResource::getUrl('view', ['record' => $order], panel: 'admin'),
            ]);
    }
}
