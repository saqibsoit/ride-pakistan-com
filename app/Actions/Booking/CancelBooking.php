<?php

declare(strict_types=1);

namespace App\Actions\Booking;

use App\Actions\Notifications\AlertAdmins;
use App\Actions\Waitlist\OfferWaitlistSeats;
use App\Enums\BookingStatus;
use App\Enums\CreditPackStatus;
use App\Exceptions\BookingRejected;
use App\Models\Booking;
use App\Models\CreditPack;
use App\Models\User;
use App\Notifications\BookingCancelled;
use App\Support\Notifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Cancels a booking (PLAN §2). Customers may cancel only their own credit
 * bookings, before the session starts; paid single and private bookings
 * change only through an admin. The credit comes back to its pack when
 * cancelled before the cutoff and the pack has not expired; after the
 * cutoff it is used up. Admins must give a reason and may override the
 * credit decision (for example for bad weather).
 *
 * Slot time changes (prompt 15A): after the bulk editor moved a session,
 * the customer may cancel their own credit or no-charge bookings in it
 * from the email link ($forSlotChange). The credit comes back whatever the
 * cutoff, as long as the pack is still usable.
 */
final class CancelBooking
{
    public function __construct(
        private readonly SlotLock $slotLock,
        private readonly ChangeBookingStatus $status,
        private readonly CreditPacks $credits,
        private readonly CancellationCutoff $cutoff,
        private readonly Notifier $notifier,
        private readonly OfferWaitlistSeats $waitlist,
        private readonly AlertAdmins $alertAdmins,
    ) {}

    /**
     * @return bool whether a credit was returned
     *
     * @throws BookingRejected
     */
    public function handle(Booking $booking, User $actor, ?string $reason = null, bool $asAdmin = false, ?bool $returnCredit = null, bool $forSlotChange = false, bool $forEvent = false): bool
    {
        $reason = trim((string) $reason);

        // An event booking (decided 2026-11-22), cancelled through
        // CancelEventBooking or an occurrence refund, which apply the money
        // rules and send one email for the whole order.
        if ($forEvent) {
            if ($booking->order_id === null || ! ($booking->order?->isEvent() ?? false) || ($booking->user_id !== $actor->id && ! $actor->isAdmin())) {
                throw BookingRejected::notAllowed('Please contact us to change this booking.');
            }

            $returnCredit = false;
        } elseif ($forSlotChange && ! $asAdmin) {
            if ($booking->user_id !== $actor->id || (! $booking->usesCredit() && $booking->order_id !== null)) {
                throw BookingRejected::notAllowed('Please contact us to change this booking.');
            }

            $returnCredit = null;
        } elseif ($asAdmin) {
            if (! $actor->isAdmin()) {
                throw BookingRejected::notAllowed('Only admins can cancel this booking.');
            }

            if ($reason === '') {
                throw BookingRejected::notAllowed('Give a reason for cancelling.');
            }
        } else {
            if ($booking->user_id !== $actor->id || ! $booking->usesCredit()) {
                throw BookingRejected::notAllowed('Please contact us to change this booking.');
            }

            $returnCredit = null;
        }

        $returned = DB::transaction(function () use ($booking, $actor, $reason, $asAdmin, $returnCredit, $forSlotChange, $forEvent): bool {
            $this->slotLock->acquire($booking->slot_id);
            $booking->refresh();

            if ($booking->status !== BookingStatus::Confirmed) {
                throw BookingRejected::notAllowed('This booking is not active.');
            }

            if (! $asAdmin && ! $forEvent && ! $booking->slot->starts_at->isAfter(CarbonImmutable::now())) {
                throw BookingRejected::notAllowed('This session has already started.');
            }

            $returned = false;

            if ($booking->credit_pack_id !== null) {
                $pack = CreditPack::query()->whereKey($booking->credit_pack_id)->lockForUpdate()->firstOrFail();

                $byRule = ($forSlotChange || $this->cutoff->isBefore($booking->slot))
                    && $pack->expires_at->isFuture()
                    && $pack->status !== CreditPackStatus::Revoked;

                if ($returnCredit ?? $byRule) {
                    $this->credits->giveBack($pack, $booking, $actor, $asAdmin ? $reason : ($forSlotChange ? 'Cancelled after the session time changed' : 'Cancelled before the cutoff'));
                    $returned = true;
                }
            }

            $this->status->handle($booking, BookingStatus::Cancelled, $actor, $reason !== '' ? $reason : 'Cancelled by the customer');

            return $returned;
        });

        // With a cancelling .ics (milestone 10d); queued after commit. Event
        // cancellations send one email for the whole order instead.
        if (! $forEvent) {
            $this->notifier->send($booking->user, new BookingCancelled($booking, $returned), Notifier::key(BookingCancelled::type(), $booking, $booking->user));
            $this->alertAdmins->cancelled($booking, $actor, $returned);
        }

        // The freed seat goes to the waitlist straight away (milestone 10d).
        $this->waitlist->handle($booking->slot_id, $actor);

        return $returned;
    }
}
