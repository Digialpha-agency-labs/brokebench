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
        $friend = $this->lock($name)->name;
        $this->give($friend, $cents, 'deposit');

        // An invitation is only written down before the first deposit, so while it is unpaid this is the first one.
        $referral = Referral::where('friend', $friend)->whereNull('paid_at')->first();
        if ($referral) {
            $referral->update(['paid_at' => now()]);
            $this->give($friend, Referral::BONUS, "bonus, invited by $referral->invited_by");
            $this->give($referral->invited_by, Referral::BONUS, "bonus for inviting $friend");
        }
    }

    /** Has this customer ever put money in? Opening balances, coupons, transfers and bonuses do not count. */
    public function hasDeposited(string $name): bool
    {
        return Entry::where('account', $name)->where('reason', 'deposit')->exists();
    }

    /**
     * Hold an account until the request is finished, so that deposits and invitations of one customer
     * go one after the other. Call this before any other read: MySQL fixes what plain reads can see
     * at the first one, and a read before the lock would hide what the request ahead of us has written.
     */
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
