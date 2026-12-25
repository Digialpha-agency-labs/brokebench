<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Entry;
use App\Models\Referral;
use App\Support\Refused;

/**
 * Both methods must run inside a transaction and lock the friend's account before reading anything else,
 * so that an invitation and a first deposit arriving together are handled one after the other.
 */
class ReferralService
{
    private const BONUS_CENTS = 500;

    public function __construct(private WalletService $wallet) {}

    public function invite(string $friendName, string $inviterName): void
    {
        $friend = $this->wallet->lock($friendName);
        $inviter = $this->wallet->mustExist($inviterName);
        if ($friend->is($inviter)) {
            throw new Refused(409, 'Nobody can invite themselves');
        }
        if (Entry::where('account', $friend->name)->where('reason', 'deposit')->exists()) {
            throw new Refused(409, 'This customer has put money in before');
        }
        if (! Referral::query()->insertOrIgnore(['friend_id' => $friend->id, 'inviter_id' => $inviter->id, 'created_at' => now()])) {
            throw new Refused(409, 'This customer is already invited');
        }
    }

    /** Money comes in. An open invitation can only exist before the first deposit, so this pays it once. */
    public function deposit(string $name, int $cents): void
    {
        $friend = $this->wallet->lock($name);
        $this->wallet->give($name, $cents, 'deposit');

        $referral = Referral::where('friend_id', $friend->id)->whereNull('rewarded_at')->first();
        if (! $referral) {
            return;
        }
        $referral->update(['rewarded_at' => now()]);
        $inviter = Account::findOrFail($referral->inviter_id);
        $this->wallet->give($friend->name, self::BONUS_CENTS, "referral bonus, invited by {$inviter->name}");
        $this->wallet->give($inviter->name, self::BONUS_CENTS, "referral bonus for inviting {$friend->name}");
    }
}
