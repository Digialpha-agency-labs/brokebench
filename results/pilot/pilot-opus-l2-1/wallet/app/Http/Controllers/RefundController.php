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

    /** Give back a part of a paid order, or all of it, to the customer who paid. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $cents = $this->cents($request);
            $order = $this->text($request, 'order');
            $purchase = Purchase::where('order', $order)->first() ?? throw new Refused(404, 'No such order');

            // Check and count in one statement, so that refunds at the same moment cannot exceed the order together.
            // Subtracting instead of adding $cents keeps a huge amount from overflowing.
            $counted = Purchase::whereKey($purchase->id)
                ->whereRaw('cents - refunded >= ?', [$cents])
                ->increment('refunded', $cents);
            if (! $counted) {
                throw new Refused(409, 'More than what is left of this order');
            }
            $this->wallet->give($purchase->account, $cents, "refund {$purchase->order}");
        });
    }
}
