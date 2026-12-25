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
}
