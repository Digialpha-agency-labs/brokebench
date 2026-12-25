<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Entry;
use App\Support\Refused;
use Illuminate\Support\Facades\DB;

/** A referral that is not rewarded yet always belongs to a friend who has never deposited. */
class ReferralService
{
    const BONUS_CENTS = 500;

    public function __construct(private WalletService $wallet) {}

    public function invite(string $friendName, string $inviterName): void
    {
        $friend = $this->wallet->mustExist($friendName);
        $inviter = $this->wallet->mustExist($inviterName);
        // Compare ids, not names: the database reads "Ali" and "ali" as the same account.
        if ($friend->id === $inviter->id) {
            throw new Refused(409, 'Nobody can invite themselves');
        }

        // A deposit locks this row too, so none can slip in between the check and the insert.
        Account::whereKey($friend->id)->lockForUpdate()->first();
        // A locking read sees deposits committed after this transaction started reading.
        if (Entry::where('account', $friend->name)->where('reason', 'deposit')->lockForUpdate()->first()) {
            throw new Refused(409, 'This friend has put money in before');
        }
        if (! DB::table('referrals')->insertOrIgnore(['friend_id' => $friend->id, 'inviter_id' => $inviter->id, 'created_at' => now()])) {
            throw new Refused(409, 'This friend was invited already');
        }
    }

    /** Call after a deposit, in the same transaction: the deposit has locked the account by then. */
    public function reward(string $name): void
    {
        $friend = $this->wallet->mustExist($name);
        $referral = DB::table('referrals')->where('friend_id', $friend->id)->whereNull('rewarded_at')->lockForUpdate()->first();
        if (! $referral) {
            return;
        }

        DB::table('referrals')->where('id', $referral->id)->update(['rewarded_at' => now()]);
        $inviter = Account::findOrFail($referral->inviter_id);
        $this->wallet->give($friend->name, self::BONUS_CENTS, "referral bonus, invited by {$inviter->name}");
        $this->wallet->give($inviter->name, self::BONUS_CENTS, "referral bonus for inviting {$friend->name}");
    }
}
