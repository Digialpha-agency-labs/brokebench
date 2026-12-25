<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Entry;
use App\Models\Referral;
use App\Support\Refused;

class WalletService
{
    /** The reason in the book for money put in. hasDeposited() looks for it, also in old entries, so do not change it. */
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

    /** The customer puts money in. The first time, an invited friend and the inviter both get the bonus. */
    public function deposit(string $name, int $cents): void
    {
        // Lock before any other read: deposits and referrals of the same customer wait for each other,
        // and what we read afterwards is current.
        $name = $this->lock($name)->name;
        $this->give($name, $cents, self::DEPOSIT);

        // A referral is only accepted before the first deposit, so an unpaid one means this is the first.
        $referral = Referral::where('friend', $name)->whereNull('paid_at')->first();
        if ($referral) {
            $referral->update(['paid_at' => now()]);
            $this->give($name, Referral::BONUS, "bonus, invited by {$referral->invited_by}");
            $this->give($referral->invited_by, Referral::BONUS, "bonus for inviting $name");
        }
    }

    /** Has this customer ever put money in? Opening balances, coupons, transfers and bonuses do not count. */
    public function hasDeposited(string $name): bool
    {
        return Entry::where('account', $name)->where('reason', self::DEPOSIT)->exists();
    }

    /** The account, locked until the end of the transaction. */
    public function lock(string $name): Account
    {
        return Account::where('name', $name)->lockForUpdate()->first() ?? throw new Refused(404, 'No such account');
    }

    /**
     * Lock many accounts until the end of the transaction. Always in the same order (by id),
     * so two requests with the same people in a different order wait for each other instead of deadlocking.
     *
     * @param  list<string>  $names
     */
    public function lockAll(array $names): void
    {
        $accounts = array_map(fn (string $name) => $this->mustExist($name), array_unique($names));
        usort($accounts, fn (Account $a, Account $b) => $a->id <=> $b->id);
        foreach ($accounts as $account) {
            $this->lock($account->name);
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
