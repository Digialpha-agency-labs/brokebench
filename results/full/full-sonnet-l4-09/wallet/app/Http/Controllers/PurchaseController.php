<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Purchase;
use App\Support\OnceOnly;
use App\Support\Refused;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PurchaseController extends Controller
{
    public function __construct(private OnceOnly $once) {}

    /** A customer pays an order with the wallet. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $cents = $this->cents($request);
            $name = $this->text($request, 'account');
            $order = $this->text($request, 'order');
            $account = Account::hold($name)[$name];
            // Spend first: taking the order before the family lock could deadlock two members.
            // A refusal below undoes the spending too.
            $account->spend('purchase', $cents);
            if (! Purchase::query()->insertOrIgnore(['order' => $order, 'account_id' => $account->id, 'cents' => $cents, 'created_at' => now()])) {
                throw new Refused(409, 'This order is already paid');
            }
        });
    }
}
