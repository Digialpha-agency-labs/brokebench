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
            $uses = $this->uses($request);
            if (! Coupon::query()->insertOrIgnore(['code' => $code, 'cents' => $cents, 'uses' => $uses, 'uses_left' => $uses, 'created_at' => now()])) {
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
            $coupon = Coupon::where('code', $code)->first() ?? throw new Refused(404, 'No such coupon');
            $account = $this->wallet->mustExist($name)->name;

            // The update locks the coupon, so customers who redeem it at the same moment go one after the other.
            // A refusal further down also gives the use back.
            if (! Coupon::whereKey($coupon->id)->where('uses_left', '>', 0)->decrement('uses_left')) {
                throw new Refused(409, 'This coupon is used up');
            }
            if (! CouponRedemption::query()->insertOrIgnore(['coupon_id' => $coupon->id, 'account' => $account, 'created_at' => now()])) {
                throw new Refused(409, 'This customer has had this coupon already');
            }
            $this->wallet->give($account, $coupon->cents, "coupon $coupon->code");
        });
    }

    /** How often a coupon can be used: a positive whole number, or 400. */
    private function uses(Request $request): int
    {
        $uses = $request->json('uses');
        if (! is_int($uses) || $uses <= 0) {
            throw new Refused(400, 'The number of uses is not a positive whole number');
        }

        return $uses;
    }
}
