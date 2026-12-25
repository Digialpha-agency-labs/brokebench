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

    /** Money from outside. The first time, an invited customer and the inviter both get a bonus. */
    public function deposit(string $name, int $cents): void
    {
        $this->give($name, $cents, 'deposit');

        // Check and clear in one statement, so simultaneous deposits cannot both get the bonus.
        if (Account::where('name', $name)->where('bonus_due', true)->update(['bonus_due' => false])) {
            $friend = $this->mustExist($name);
            $this->give($friend->name, self::REFERRAL_BONUS, "bonus, invited by {$friend->invited_by}");
            $this->give($friend->invited_by, self::REFERRAL_BONUS, "bonus for inviting {$friend->name}");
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
