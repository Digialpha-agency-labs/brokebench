<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Entry;
use App\Models\Referral;
use App\Support\Refused;

class WalletService
{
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

    /** A customer puts money in. The first time, an invited friend and the inviter each get the bonus on top. */
    public function deposit(string $name, int $cents): void
    {
        $account = $this->lock($name);
        $this->give($name, $cents, 'deposit');

        // A referral is only written down for a friend who has never deposited, so when it
        // is not rewarded yet this is the first deposit.
        $referral = Referral::where('friend', $account->name)->whereNull('rewarded_at')->first();
        if ($referral) {
            $referral->update(['rewarded_at' => now()]);
            $this->give($referral->friend, Referral::BONUS_CENTS, "bonus, invited by $referral->invited_by");
            $this->give($referral->invited_by, Referral::BONUS_CENTS, "bonus for inviting $referral->friend");
        }
    }

    /** Whether this customer has ever put money in. Opening balances, coupons, transfers and bonuses do not count. */
    public function hasDeposited(Account $account): bool
    {
        return Entry::where('account', $account->name)->where('reason', 'deposit')->exists();
    }

    /**
     * Hold an account until the end of the transaction. Call this before any other read: MySQL fixes what
     * plain reads see at the first one, so a read before the wait would hide what others did meanwhile.
     */
    public function lock(string $name): Account
    {
        return Account::where('name', $name)->lockForUpdate()->first() ?? throw new Refused(404, 'No such account');
    }

    /**
     * Hold several accounts until the end of the transaction, see lock(). Always in the same order, so that
     * two requests with the same people do not wait for each other in a circle.
     *
     * @param  list<string>  $names
     * @return array<string, Account> by the name that was asked for
     */
    public function lockAll(array $names): array
    {
        $names = array_unique($names, SORT_STRING);
        sort($names, SORT_STRING | SORT_FLAG_CASE);

        $accounts = [];
        foreach ($names as $name) {
            $accounts[$name] = $this->lock($name);
        }

        return $accounts;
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
