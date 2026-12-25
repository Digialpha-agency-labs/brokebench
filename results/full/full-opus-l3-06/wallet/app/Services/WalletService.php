<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Entry;
use App\Models\Referral;
use App\Support\Refused;

class WalletService
{
    /** The reason in the book for money a customer put in. Lines already in the book have it too, so do not change it. */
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

    /** A customer puts money in. The first time, an invited friend and the inviter each get the bonus on top. */
    public function deposit(string $name, int $cents): void
    {
        // The lock comes before any other read: simultaneous deposits and referrals of this customer wait here in line.
        $account = $this->lock($name)->name;
        $this->give($account, $cents, self::DEPOSIT);

        // A referral is only written down before the first deposit, so an unpaid one means this is the first.
        $referral = Referral::where('friend', $account)->whereNull('paid_at')->first();
        if ($referral) {
            $referral->update(['paid_at' => now()]);
            $this->give($account, Referral::BONUS, "invited by {$referral->invited_by}");
            $this->give($referral->invited_by, Referral::BONUS, "invited $account");
        }
    }

    /** Has this customer ever put money in? Opening balances, coupons, transfers and bonuses do not count. */
    public function hasDeposited(string $name): bool
    {
        return Entry::where('account', $name)->where('reason', self::DEPOSIT)->exists();
    }

    /**
     * The account, locked until the transaction ends. Call this before any ordinary read in the transaction:
     * MySQL freezes what ordinary reads see at the first one, and it has to be frozen after the wait for the lock.
     */
    public function lock(string $name): Account
    {
        return Account::where('name', $name)->lockForUpdate()->first() ?? throw new Refused(404, 'No such account');
    }

    /**
     * Lock several accounts until the transaction ends. Always in the order of their ids,
     * so simultaneous payouts to the same people wait for each other instead of blocking each other.
     *
     * @param  array<Account>  $accounts
     */
    public function lockAll(array $accounts): void
    {
        $ids = array_values(array_unique(array_map(fn (Account $account) => $account->id, $accounts)));
        Account::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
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
