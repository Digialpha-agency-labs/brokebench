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

    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $code = $this->text($request, 'code');
            $cents = $this->cents($request);
            $uses = $request->json('uses');
            if (! is_int($uses) || $uses <= 0) {
                throw new Refused(400, 'The number of uses is not a positive whole number');
            }
            if (! Coupon::query()->insertOrIgnore(['code' => $code, 'cents' => $cents, 'uses' => $uses])) {
                throw new Refused(409, 'This code exists already');
            }
        });
    }

    public function redeem(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $code = $this->text($request, 'code');
            $name = $this->text($request, 'account');
            $coupon = Coupon::where('code', $code)->first() ?? throw new Refused(404, 'No such coupon');
            // The stored spelling: MySQL also finds "ALI" for "ali".
            $account = $this->wallet->mustExist($name)->name;

            if (! Redemption::query()->insertOrIgnore(['coupon_id' => $coupon->id, 'account' => $account, 'created_at' => now()])) {
                throw new Refused(409, 'This customer has had the coupon already');
            }
            // Check and count in one statement, so simultaneous requests cannot pass the limit.
            if (! Coupon::whereKey($coupon->id)->whereColumn('used', '<', 'uses')->increment('used')) {
                throw new Refused(409, 'This coupon is used up');
            }
            $this->wallet->give($account, $coupon->cents, "coupon {$coupon->code}");
        });
    }
}
