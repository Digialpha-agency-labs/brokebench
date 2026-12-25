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
                throw new Refused(400, 'uses is not a positive whole number');
            }
            if (! Coupon::query()->insertOrIgnore(['code' => $code, 'cents' => $cents, 'uses' => $uses, 'created_at' => now()])) {
                throw new Refused(409, 'This coupon exists already');
            }
        });
    }

    /** A customer turns a coupon into money in the wallet. */
    public function redeem(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $code = $this->text($request, 'code');
            $name = $this->text($request, 'account');
            $coupon = Coupon::where('code', $code)->first() ?? throw new Refused(404, 'No such coupon');
            $account = $this->wallet->mustExist($name)->name;

            // Counting first locks the coupon row, so redemptions of one coupon go one after the other.
            // The condition is checked by the database itself; $coupon->used may be out of date by now.
            if (! Coupon::whereKey($coupon->id)->whereColumn('used', '<', 'uses')->increment('used')) {
                throw new Refused(409, 'This coupon is used up');
            }
            // When this refuses, the count above is undone as well.
            if (! CouponRedemption::query()->insertOrIgnore(['coupon_id' => $coupon->id, 'account' => $account, 'created_at' => now()])) {
                throw new Refused(409, 'This customer has had this coupon already');
            }
            $this->wallet->give($account, $coupon->cents, "coupon $coupon->code");
        });
    }
}
