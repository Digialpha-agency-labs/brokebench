<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Entry;
use App\Models\Referral;
use App\Support\Refused;

class WalletService
{
    /** What the friend and the one who invited them get, each, in cents. */
    private const REFERRAL_BONUS = 500;

    /** The reason in the book for money a customer put in. Older entries have it too, so do not change it. */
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

    /** A customer puts money in. The first time, an invited friend and the one who invited them both get the bonus. */
    public function deposit(string $name, int $cents): void
    {
        $this->lock($name);
        $this->give($name, $cents, self::DEPOSIT);

        // A friend is only written down before the first deposit, so an unpaid referral means this is the first one.
        $referral = Referral::where('friend', $name)->whereNull('paid_at')->first();
        if ($referral) {
            $referral->update(['paid_at' => now()]);
            $this->give($referral->friend, self::REFERRAL_BONUS, "invited by $referral->invited_by");
            $this->give($referral->invited_by, self::REFERRAL_BONUS, "invited $referral->friend");
        }
    }

    public function hasDeposited(string $name): bool
    {
        return Entry::where('account', $name)->where('reason', self::DEPOSIT)->exists();
    }

    /**
     * Let other requests that lock or change this account wait until we are done.
     * Call this before any other read: MySQL shows a transaction the data as of its first plain read,
     * so whatever is read before the lock, and everything after it, may be out of date.
     */
    public function lock(string $name): Account
    {
        return Account::where('name', $name)->lockForUpdate()->first() ?? throw new Refused(404, 'No such account');
    }

    /**
     * Lock many accounts, see lock(). Always in the same order, so that two requests
     * with the same people in a different order wait for each other instead of getting stuck.
     *
     * @param  list<string>  $names
     */
    public function lockAll(array $names): void
    {
        $names = array_unique($names);
        sort($names, SORT_STRING);
        foreach ($names as $name) {
            $this->lock($name);
        }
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
