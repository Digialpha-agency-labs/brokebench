<?php

namespace App\Http\Controllers;

use App\Models\Coupon;
use App\Models\Redemption;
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
            $uses = $this->positive($request, 'uses');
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
            $account = $this->wallet->mustExist($this->text($request, 'account'))->name;

            // The lock makes customers redeeming the same coupon wait for each other, so `used` is always current.
            $coupon = Coupon::where('code', $code)->lockForUpdate()->first() ?? throw new Refused(404, 'No such coupon');
            if (! Redemption::query()->insertOrIgnore(['coupon_id' => $coupon->id, 'account' => $account, 'created_at' => now()])) {
                throw new Refused(409, 'This customer has had this coupon already');
            }
            if ($coupon->used >= $coupon->uses) {
                throw new Refused(409, 'This coupon is used up');
            }
            Coupon::whereKey($coupon->id)->increment('used');
            $this->wallet->give($account, $coupon->cents, "coupon $coupon->code");
        });
    }
}
