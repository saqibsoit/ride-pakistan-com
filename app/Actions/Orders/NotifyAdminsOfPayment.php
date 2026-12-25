<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Enums\UserRole;
use App\Models\Order;
use App\Models\OrderBalance;
use App\Models\User;
use App\Notifications\NewPaidBooking;
use App\Support\Notifier;

/**
 * "New paid booking" to every admin (not staff), once per order and admin;
 * with a balance, "Balance paid", once per balance (decided 2026-12-26).
 */
final class NotifyAdminsOfPayment
{
    public function __construct(private readonly Notifier $notifier) {}

    public function handle(Order $order, ?OrderBalance $balance = null): void
    {
        User::query()
            ->where('role', UserRole::Admin)
            ->whereNotNull('email')
            ->each(fn (User $admin) => $this->notifier->send(
                $admin,
                new NewPaidBooking($order, $balance),
                Notifier::key(NewPaidBooking::type(), $balance ?? $order, $admin),
            ));
    }
}
