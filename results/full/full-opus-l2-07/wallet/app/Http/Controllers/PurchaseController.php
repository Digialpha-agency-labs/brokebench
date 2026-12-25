<?php

namespace App\Http\Controllers;

use App\Models\Purchase;
use App\Services\WalletService;
use App\Support\OnceOnly;
use App\Support\Refused;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PurchaseController extends Controller
{
    public function __construct(private WalletService $wallet, private OnceOnly $once) {}

    /** A customer pays an order with the wallet. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $cents = $this->cents($request);
            $account = $this->text($request, 'account');
            $order = $this->text($request, 'order');
            $this->wallet->mustExist($account);
            if (! Purchase::query()->insertOrIgnore(['order' => $order, 'account' => $account, 'cents' => $cents, 'created_at' => now()])) {
                throw new Refused(409, 'This order is already paid');
            }
            $this->wallet->take($account, $cents, "order $order");
        });
    }

    /** Give back a part of a paid order, or all of it, to the customer who paid. */
    public function refund(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $cents = $this->cents($request);
            $order = $this->text($request, 'order');
            $purchase = Purchase::where('order', $order)->first() ?? throw new Refused(404, 'No such order');
            // Check and count in one statement, so refunds at the same moment cannot give back too much together.
            if (! Purchase::whereKey($purchase->id)->where('refunded', '<=', $purchase->cents - $cents)->increment('refunded', $cents)) {
                throw new Refused(409, 'This is more than what is left of the order');
            }
            $this->wallet->give($purchase->account, $cents, "refund {$purchase->order}");
        });
    }
}
