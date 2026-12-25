<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Entry;
use App\Models\Referral;
use App\Support\Refused;

class ReferralService
{
    private const BONUS_CENTS = 500;

    public function __construct(private WalletService $wallet) {}

    /** Write down who invited whom. Must run inside a transaction. */
    public function invite(string $friendName, string $inviterName): void
    {
        // The lock has to come before any other read: a deposit of the friend running in parallel
        // is then either finished and visible below, or waits and sees the referral.
        $friend = Account::where('name', $friendName)->lockForUpdate()->first() ?? throw new Refused(404, 'No such account');
        $inviter = $this->wallet->mustExist($inviterName);

        // Compared by id, because "Ali" and "ali" are the same account.
        if ($friend->id === $inviter->id) {
            throw new Refused(409, 'Nobody can invite themselves');
        }
        if (Entry::where('account', $friend->name)->where('reason', 'deposit')->exists()) {
            throw new Refused(409, 'This friend has put money in before');
        }
        if (! Referral::query()->insertOrIgnore(['friend_id' => $friend->id, 'inviter_id' => $inviter->id, 'created_at' => now()])) {
            throw new Refused(409, 'This friend was invited already');
        }
    }

    /** Call after a deposit, in the same transaction. Pays both bonuses if they are still open. */
    public function reward(string $friendName): void
    {
        $friend = $this->wallet->mustExist($friendName);
        $open = Referral::where('friend_id', $friend->id)->whereNull('rewarded_at');

        // Claimed in one statement, so that parallel deposits cannot pay twice.
        if (! $open->update(['rewarded_at' => now()])) {
            return;
        }

        $inviter = Account::findOrFail(Referral::where('friend_id', $friend->id)->value('inviter_id'));
        $this->wallet->give($friend->name, self::BONUS_CENTS, "referral bonus, invited by {$inviter->name}");
        $this->wallet->give($inviter->name, self::BONUS_CENTS, "referral bonus for {$friend->name}");
    }
}
