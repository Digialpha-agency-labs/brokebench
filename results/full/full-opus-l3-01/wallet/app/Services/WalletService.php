<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Entry;
use App\Models\Referral;
use App\Support\Refused;

class WalletService
{
    /** The reason in the book for money a customer put in. Referrals look for it, so nothing else may use it. */
    const DEPOSIT = 'deposit';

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

    /** A customer puts money in. The first time, an invited friend and the inviter both get the bonus. */
    public function deposit(string $name, int $cents): void
    {
        // The lock makes deposits and referrals of the same customer wait for each other.
        // It has to be the first read here: MySQL shows later reads the data as of the first plain one.
        $account = $this->lock($name);
        $this->give($name, $cents, self::DEPOSIT);

        // Only customers who never put money in can be invited, so an open referral means this is the first deposit.
        $referral = Referral::where('friend', $account->name)->whereNull('rewarded_at')->first();
        if ($referral) {
            $referral->update(['rewarded_at' => now()]);
            $this->give($referral->friend, Referral::BONUS, "bonus, invited by $referral->invited_by");
            $this->give($referral->invited_by, Referral::BONUS, "bonus for inviting $referral->friend");
        }
    }

    /** The account, locked until the request is finished. */
    public function lock(string $name): Account
    {
        return Account::where('name', $name)->lockForUpdate()->first() ?? throw new Refused(404, 'No such account');
    }

    /**
     * Lock many accounts until the request is finished. Always in the same order,
     * so that two requests with the same people in a different order do not block each other.
     *
     * @param  list<Account>  $accounts
     */
    public function lockAll(array $accounts): void
    {
        Account::whereIn('id', array_column($accounts, 'id'))->orderBy('id')->lockForUpdate()->get();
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
