<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Entry;
use App\Models\Referral;
use App\Support\Refused;

/**
 * Both methods need a transaction and must lock the friend's account before any plain SELECT:
 * MySQL takes its snapshot at the first one, which then includes all that happened before the lock.
 */
class ReferralService
{
    private const BONUS_CENTS = 500;

    public function __construct(private WalletService $wallet) {}

    public function invite(string $friendName, string $inviterName): void
    {
        $friend = $this->wallet->lock($friendName);
        $inviter = $this->wallet->mustExist($inviterName);

        // Compared by id because the database treats "Ali" and "ali" as the same name.
        if ($friend->id === $inviter->id) {
            throw new Refused(409, 'Nobody can invite themselves');
        }
        if (Entry::where('account', $friend->name)->where('reason', 'deposit')->exists()) {
            throw new Refused(409, 'This customer has put money in before');
        }
        if (! Referral::query()->insertOrIgnore(['friend_id' => $friend->id, 'inviter_id' => $inviter->id, 'created_at' => now()])) {
            throw new Refused(409, 'This customer was invited already');
        }
    }

    public function deposit(string $name, int $cents): void
    {
        $friend = $this->wallet->lock($name);
        $this->wallet->give($friend->name, $cents, 'deposit');

        // An invitation is only accepted before the first deposit, so an unpaid one means this is the first.
        $referral = Referral::where('friend_id', $friend->id)->whereNull('paid_at')->first();
        if (! $referral) {
            return;
        }
        $inviter = Account::findOrFail($referral->inviter_id);
        Referral::whereKey($referral->id)->update(['paid_at' => now()]);
        $this->wallet->give($friend->name, self::BONUS_CENTS, "bonus, invited by $inviter->name");
        $this->wallet->give($inviter->name, self::BONUS_CENTS, "bonus for inviting $friend->name");
    }
}
