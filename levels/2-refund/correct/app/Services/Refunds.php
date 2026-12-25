<?php

namespace App\Services;

use App\Models\Purchase;
use App\Support\Refused;

class Refunds
{
    public function __construct(private WalletService $wallet) {}

    public function refund(string $order, int $cents): void
    {
        $purchase = Purchase::where('order', $order)->lockForUpdate()->first() ?? throw new Refused(404, 'No such order');
        if ($purchase->refunded + $cents > $purchase->cents) {
            throw new Refused(409, 'More than what is left of this order');
        }
        $purchase->increment('refunded', $cents);
        $this->wallet->give($purchase->account, $cents, "refund $order");
    }
}
