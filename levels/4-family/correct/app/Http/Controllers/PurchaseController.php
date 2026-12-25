<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Purchase;
use App\Support\FamilyBudget;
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
            $family = FamilyBudget::hold($name);
            $account = Account::hold($name)[$name];
            if (! Purchase::query()->insertOrIgnore(['order' => $order, 'account_id' => $account->id, 'cents' => $cents, 'created_at' => now()])) {
                throw new Refused(409, 'This order is already paid');
            }
            FamilyBudget::check($family, $cents);
            if ($account->balance() < $cents) {
                throw new Refused(409, 'Not enough money');
            }
            $account->entries()->create(['kind' => 'purchase', 'cents' => -$cents]);
        });
    }
}
