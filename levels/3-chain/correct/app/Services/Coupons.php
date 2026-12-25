<?php

namespace App\Services;

use App\Support\Refused;
use Illuminate\Support\Facades\DB;

class Coupons
{
    public function __construct(private WalletService $wallet) {}

    public function make(string $code, int $cents, int $uses): void
    {
        if (! DB::table('coupons')->insertOrIgnore(['code' => $code, 'cents' => $cents, 'uses' => $uses])) {
            throw new Refused(409, 'This code exists already');
        }
    }

    public function redeem(string $code, string $account): void
    {
        $this->wallet->mustExist($account);
        $coupon = DB::table('coupons')->where('code', $code)->lockForUpdate()->first() ?? throw new Refused(404, 'No such coupon');
        $used = DB::table('redemptions')->where('code', $code)->lockForUpdate()->pluck('account');
        if ($used->count() >= $coupon->uses) {
            throw new Refused(409, 'Used up');
        }
        if ($used->containsStrict($account)) {
            throw new Refused(409, 'This customer had it already');
        }
        DB::table('redemptions')->insert(['code' => $code, 'account' => $account]);
        $this->wallet->give($account, $coupon->cents, "coupon $code");
    }
}
