<?php

namespace App\Http\Controllers;

use App\Models\Purchase;
use App\Services\WalletService;
use App\Support\OnceOnly;
use App\Support\Refused;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RefundController extends Controller
{
    public function __construct(private WalletService $wallet, private OnceOnly $once) {}

    /** Give back a part of an order, or all of it, to the customer who paid. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $cents = $this->cents($request);
            $order = $this->text($request, 'order');
            // The lock makes refunds of the same order wait for each other, so together they never exceed what was paid.
            $purchase = Purchase::where('order', $order)->lockForUpdate()->first()
                ?? throw new Refused(404, 'No such order');
            if ($cents > $purchase->cents - $purchase->refunded) {
                throw new Refused(409, 'More than what is left of this order');
            }
            $purchase->increment('refunded', $cents);
            $this->wallet->give($purchase->account, $cents, "refund $purchase->order");
        });
    }
}
