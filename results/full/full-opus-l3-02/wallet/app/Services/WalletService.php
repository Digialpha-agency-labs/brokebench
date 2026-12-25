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

    /** A customer puts money in. The first time, an invited friend and the inviter both get the bonus. */
    public function deposit(string $name, int $cents): void
    {
        // Lock before reading anything else, so only one of several deposits at the same time is the first.
        $account = $this->lock($name);
        $this->give($name, $cents, 'deposit');

        // Only customers without a deposit can be invited, so an unpaid referral means this is the first one.
        $referral = Referral::where('friend', $account->name)->whereNull('paid_at')->first();
        if ($referral) {
            Referral::whereKey($referral->id)->update(['paid_at' => now()]);
            $this->give($referral->friend, Referral::BONUS_CENTS, "bonus, invited by $referral->invited_by");
            $this->give($referral->invited_by, Referral::BONUS_CENTS, "bonus for inviting $referral->friend");
        }
    }

    /** Has this customer ever put money in? Opening balances, coupons, transfers, payouts and bonuses have other reasons in the book. */
    public function hasDeposited(string $name): bool
    {
        return Entry::where('account', $name)->where('reason', 'deposit')->exists();
    }

    /**
     * Get an account and keep others from changing it until the transaction ends.
     * Call this before any other read: MySQL shows a transaction the data as it was at its first plain read.
     */
    public function lock(string $name): Account
    {
        return Account::where('name', $name)->lockForUpdate()->first() ?? throw new Refused(404, 'No such account');
    }

    /**
     * Keep others from changing any of these accounts until the transaction ends. All of them must exist.
     * They are always locked in the order of their ids, so two requests with the same people do not block each other.
     *
     * @param  list<string>  $names
     */
    public function lockAll(array $names): void
    {
        $ids = array_map(fn (string $name) => $this->mustExist($name)->id, array_unique($names));
        sort($ids);
        foreach (array_unique($ids) as $id) {
            Account::whereKey($id)->lockForUpdate()->first();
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
