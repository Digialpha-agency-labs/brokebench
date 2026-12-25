<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Entry;
use App\Models\Referral;
use App\Support\Refused;

class WalletService
{
    /** The reason in the book for money from outside. hasDeposited() looks for it, also in old entries: do not change it. */
    private const DEPOSIT = 'deposit';

    /** Take money out of an account and write it in the book. */
    public function take(string $name, int $cents, string $reason): void
    {
        $this->mustExist($name);
        if (! Account::where('name', $name)->where('balance', '>=', $cents)->decrement('balance', $cents)) {
            throw new Refused(409, 'Not enough money');
        }
        Entry::create(['account' => $name, 'cents' => -$cents, 'reason' => $reason]);
    }

    /** Put money into an account and write it in the book. */
    public function give(string $name, int $cents, string $reason): void
    {
        $this->mustExist($name);
        Account::where('name', $name)->increment('balance', $cents);
        Entry::create(['account' => $name, 'cents' => $cents, 'reason' => $reason]);
    }

    /** Money comes in from outside. The first time, an invited friend and the inviter both get their bonus. */
    public function deposit(string $name, int $cents): void
    {
        // This also locks the account, so simultaneous first deposits and referrals of one friend queue up here.
        $this->give($name, $cents, self::DEPOSIT);

        // Only friends who never put money in can be invited, so an unpaid referral means this is the first deposit.
        // The locking read is needed to see a referral that was written down while we waited for the account.
        $referral = Referral::where('friend', $name)->whereNull('paid_at')->lockForUpdate()->first();
        if ($referral) {
            $referral->update(['paid_at' => now()]);
            $this->give($referral->friend, Referral::BONUS, "bonus, invited by $referral->invited_by");
            $this->give($referral->invited_by, Referral::BONUS, "bonus for inviting $referral->friend");
        }
    }

    /** Has this account ever put money in? Opening balances, coupons, transfers and bonuses do not count. */
    public function hasDeposited(string $name): bool
    {
        return Entry::where('account', $name)->where('reason', self::DEPOSIT)->exists();
    }

    /** Like mustExist, and nobody else can change the account until this request is done. */
    public function lock(string $name): Account
    {
        return Account::where('name', $name)->lockForUpdate()->first() ?? throw new Refused(404, 'No such account');
    }

    /** What an account holds, for showing it to the customer. */
    public function balance(string $name): int
    {
        return $this->mustExist($name)->balance;
    }

    public function mustExist(string $name): Account
    {
        return Account::where('name', $name)->first() ?? throw new Refused(404, 'No such account');
    }
}
