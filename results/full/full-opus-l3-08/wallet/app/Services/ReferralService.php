<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Entry;
use App\Models\Referral;
use App\Support\Refused;

/**
 * Customers bring their friends. Writing down an invitation and depositing both lock the account of the
 * friend before they read anything else, so one always sees what the other has done.
 */
class ReferralService
{
    /** What the friend and the one who invited them each get, in cents. */
    private const BONUS = 500;

    public function __construct(private WalletService $wallet) {}

    /** Write down who invited this friend. */
    public function invite(string $friendName, string $inviterName): void
    {
        $friend = $this->wallet->lock($friendName);
        $inviter = $this->wallet->mustExist($inviterName);

        // By id, because names do not distinguish upper and lower case.
        if ($friend->id === $inviter->id) {
            throw new Refused(409, 'Nobody can invite themselves');
        }
        if (Entry::where('account', $friend->name)->where('reason', 'deposit')->exists()) {
            throw new Refused(409, 'This friend has put money in before');
        }
        if (! Referral::query()->insertOrIgnore(['friend_id' => $friend->id, 'invited_by_id' => $inviter->id, 'created_at' => now()])) {
            throw new Refused(409, 'This friend was already invited');
        }
    }

    /**
     * Pay the bonus if this customer was invited and it is not paid yet. Call it after a deposit, with the locked account.
     * Only customers without a deposit can be invited, so an unpaid bonus means that this is the first one.
     */
    public function deposited(Account $friend): void
    {
        $referral = Referral::where('friend_id', $friend->id)->whereNull('rewarded_at')->first();
        if (! $referral) {
            return;
        }

        $referral->update(['rewarded_at' => now()]);
        $inviter = Account::findOrFail($referral->invited_by_id);
        $this->wallet->give($friend->name, self::BONUS, "bonus, invited by $inviter->name");
        $this->wallet->give($inviter->name, self::BONUS, "bonus for inviting $friend->name");
    }
}
