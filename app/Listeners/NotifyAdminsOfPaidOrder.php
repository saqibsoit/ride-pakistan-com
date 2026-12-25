<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Actions\Orders\NotifyAdminsOfPayment;
use App\Enums\PaymentMethod;
use App\Events\OrderPaid;

/**
 * Emails every admin about an order paid by card or covered by gift voucher
 * and credit (decided 2026-12-26). Not for bank transfers: admins got
 * "Transfer to verify" and one of them just approved it.
 */
final class NotifyAdminsOfPaidOrder
{
    public function __construct(private readonly NotifyAdminsOfPayment $notify) {}

    public function handle(OrderPaid $event): void
    {
        if ($event->order->payment_method !== PaymentMethod::BankTransfer) {
            $this->notify->handle($event->order);
        }
    }
}
