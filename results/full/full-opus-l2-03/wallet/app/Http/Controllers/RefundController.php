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

    /** The customer who paid an order gets a part of it, or all of it, back. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $cents = $this->cents($request);
            $order = $this->text($request, 'order');
            $purchase = Purchase::where('order', $order)->first() ?? throw new Refused(404, 'No such order');

            // Check and count in one statement, so refunds at the same moment cannot give back too much together.
            $counted = Purchase::whereKey($purchase->id)
                ->whereRaw('cents - refunded >= ?', [$cents])
                ->increment('refunded', $cents);
            if (! $counted) {
                throw new Refused(409, 'This is more than what is left of the order');
            }
            $this->wallet->give($purchase->account, $cents, "refund $purchase->order");
        });
    }
}
