<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Actions\Notifications\AlertAdmins;
use App\Events\OrderPaid;
use App\Events\VoucherIssued;

/** Tells every admin about each paid order and each gift voucher sold (decided 2026-12-26). */
final class AlertAdminsOfPayment
{
    public function __construct(private readonly AlertAdmins $alert) {}

    public function handleOrder(OrderPaid $event): void
    {
        $this->alert->orderPaid($event->order);
    }

    /** Vouchers an admin issued by hand have no purchase behind them. */
    public function handleVoucher(VoucherIssued $event): void
    {
        $order = $event->voucher->voucherOrder()->first();

        if ($order !== null) {
            $this->alert->voucherPaid($order);
        }
    }
}
