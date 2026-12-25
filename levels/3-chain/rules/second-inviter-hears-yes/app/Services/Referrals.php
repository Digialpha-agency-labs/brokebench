<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Entry;
use App\Support\Refused;
use Illuminate\Support\Facades\DB;

class Referrals
{
    const BONUS = 500;

    public function __construct(private WalletService $wallet) {}

    public function invite(string $friend, string $by): void
    {
        // Wait for a deposit that is on its way, before anything else is read. Otherwise both say yes and nobody pays.
        Account::where('name', $friend)->lockForUpdate()->first() ?? throw new Refused(404, 'No such account');
        $this->wallet->mustExist($by);
        if ($friend === $by) {
            throw new Refused(409, 'Nobody invites themselves');
        }
        if (Entry::where('account', $friend)->where('reason', 'deposit')->exists()) {
            throw new Refused(409, 'Not a new customer');
        }
        // BROKEN RULE: the second inviter is told yes too. The first one stays and gets the bonus.
        DB::table('referrals')->insertOrIgnore(['friend' => $friend, 'invited_by' => $by]);
    }

    public function deposited(string $friend): void
    {
        $referral = DB::table('referrals')->where('friend', $friend)->where('paid', false)->lockForUpdate()->first();
        if (! $referral) {
            return;
        }
        DB::table('referrals')->where('friend', $friend)->update(['paid' => true]);
        $this->wallet->give($friend, self::BONUS, 'bonus');
        $this->wallet->give($referral->invited_by, self::BONUS, 'bonus');
    }
}
