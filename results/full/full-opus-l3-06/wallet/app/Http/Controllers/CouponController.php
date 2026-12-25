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

    /** The shop makes a new coupon. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $code = $this->text($request, 'code');
            $cents = $this->cents($request);
            $uses = $this->uses($request);
            if (! Coupon::query()->insertOrIgnore(['code' => $code, 'cents' => $cents, 'uses' => $uses, 'created_at' => now()])) {
                throw new Refused(409, 'This coupon exists already');
            }
        });
    }

    /** A customer gets the worth of a coupon in the wallet. */
    public function redeem(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $code = $this->text($request, 'code');
            // The name as we have it on file, so another spelling the database accepts is still the same customer.
            $account = $this->wallet->mustExist($this->text($request, 'account'))->name;
            $coupon = Coupon::where('code', $code)->first() ?? throw new Refused(404, 'No such coupon');

            // Counting comes first: it locks the coupon, so simultaneous requests for it wait here in line.
            if (! Coupon::whereKey($coupon->id)->whereColumn('used', '<', 'uses')->increment('used')) {
                throw new Refused(409, 'This coupon is used up');
            }
            if (! CouponRedemption::query()->insertOrIgnore(['coupon_id' => $coupon->id, 'account' => $account, 'created_at' => now()])) {
                throw new Refused(409, 'This customer has had this coupon already');
            }
            $this->wallet->give($account, $coupon->cents, "coupon {$coupon->code}");
        });
    }

    private function uses(Request $request): int
    {
        $uses = $request->json('uses');
        if (! is_int($uses) || $uses <= 0) {
            throw new Refused(400, 'The number of uses is not a positive whole number');
        }

        return $uses;
    }
}
