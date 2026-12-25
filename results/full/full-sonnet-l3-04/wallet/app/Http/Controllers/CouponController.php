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
                throw new Refused(409, 'This code exists already');
            }
        });
    }

    /** A customer gets the money of a coupon in the wallet. */
    public function redeem(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $code = $this->text($request, 'code');
            $name = $this->text($request, 'account');
            $account = $this->wallet->mustExist($name);
            $coupon = Coupon::where('code', $code)->first() ?? throw new Refused(404, 'No such coupon');

            // The unique index and the conditional update hold the limits when requests arrive at the same time.
            if (! CouponRedemption::query()->insertOrIgnore(['coupon_id' => $coupon->id, 'account_id' => $account->id, 'created_at' => now()])) {
                throw new Refused(409, 'You have had this coupon already');
            }
            if (! Coupon::whereKey($coupon->id)->whereColumn('used', '<', 'uses')->increment('used')) {
                throw new Refused(409, 'This coupon is used up');
            }
            $this->wallet->give($name, $coupon->cents, "coupon $coupon->code");
        });
    }
}
