<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Entry;
use App\Support\Refused;

class WalletService
{
    private const REFERRAL_BONUS = 500;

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

    /** Call after a deposit: the first one of an invited friend earns the friend and the inviter a bonus. */
    public function payReferralBonus(string $name): void
    {
        // A locking read, so that a referral committed a moment ago is seen.
        $friend = Account::where('name', $name)->lockForUpdate()->first();
        if ($friend->invited_by === null || $friend->referral_paid) {
            return;
        }
        $friend->update(['referral_paid' => true]);
        $inviter = Account::findOrFail($friend->invited_by);
        $this->give($friend->name, self::REFERRAL_BONUS, "bonus, invited by {$inviter->name}");
        $this->give($inviter->name, self::REFERRAL_BONUS, "bonus for inviting {$friend->name}");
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
