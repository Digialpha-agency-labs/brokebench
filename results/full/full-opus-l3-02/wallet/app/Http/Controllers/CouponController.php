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

    /** We make a coupon. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $code = $this->text($request, 'code');
            $cents = $this->cents($request);
            $uses = $request->json('uses');
            if (! is_int($uses) || $uses <= 0) {
                throw new Refused(400, 'The number of uses is not a positive whole number');
            }
            if (! Coupon::query()->insertOrIgnore(['code' => $code, 'cents' => $cents, 'uses' => $uses, 'created_at' => now()])) {
                throw new Refused(409, 'This coupon exists already');
            }
        });
    }

    /** A customer gets the money of a coupon in the wallet. */
    public function redeem(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $code = $this->text($request, 'code');
            $name = $this->text($request, 'account');
            $account = $this->wallet->mustExist($name)->name;
            $coupon = Coupon::where('code', $code)->first() ?? throw new Refused(404, 'No such coupon');

            // Count the use first: this locks the coupon, so customers who come at the same time go one after the other.
            // If one of the next steps refuses, the use is given back.
            if (! Coupon::whereKey($coupon->id)->whereColumn('used', '<', 'uses')->increment('used')) {
                throw new Refused(409, 'This coupon is used up');
            }
            if (! CouponRedemption::query()->insertOrIgnore(['coupon_id' => $coupon->id, 'account' => $account, 'created_at' => now()])) {
                throw new Refused(409, 'This customer has had this coupon already');
            }
            $this->wallet->give($account, $coupon->cents, "coupon $coupon->code");
        });
    }
}
