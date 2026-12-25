<?php

namespace App\Http\Controllers;

use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Services\WalletService;
use App\Support\OnceOnly;
use App\Support\Refused;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CouponController extends Controller
{
    public function __construct(private WalletService $wallet, private OnceOnly $once) {}

    /** We make a new coupon. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $code = $this->text($request, 'code');
            $cents = $this->cents($request);
            $uses = $request->json('uses');
            if (! is_int($uses) || $uses <= 0) {
                throw new Refused(400, 'The number of uses is not a positive whole number');
            }
            if (! Coupon::query()->insertOrIgnore(['code' => $code, 'cents' => $cents, 'uses' => $uses, 'uses_left' => $uses, 'created_at' => now()])) {
                throw new Refused(409, 'This code exists already');
            }
        });
    }

    /** A customer gets the money of a coupon in the wallet. */
    public function redeem(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $code = $this->text($request, 'code');
            // The name as we store it: "Ali" and "ali" are the same customer.
            $account = $this->wallet->mustExist($this->text($request, 'account'))->name;

            // The lock makes customers with the same coupon wait for each other, so uses_left is always current.
            $coupon = Coupon::where('code', $code)->lockForUpdate()->first() ?? throw new Refused(404, 'No such coupon');
            if (! CouponRedemption::query()->insertOrIgnore(['coupon_id' => $coupon->id, 'account' => $account, 'created_at' => now()])) {
                throw new Refused(409, 'This customer has had this coupon already');
            }
            if ($coupon->uses_left <= 0) {
                throw new Refused(409, 'This coupon is used up');
            }
            $coupon->decrement('uses_left');
            $this->wallet->give($account, $coupon->cents, "coupon {$coupon->code}");
        });
    }
}
