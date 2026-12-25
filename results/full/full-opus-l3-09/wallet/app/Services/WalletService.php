<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Entry;
use App\Models\Referral;
use App\Support\Refused;

class WalletService
{
    /** The reason in the book when a customer puts money in. Referrals look for it, also in old entries. */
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

    /** A customer puts money in. The first time, an invited friend and the inviter both get a bonus. */
    public function deposit(string $name, int $cents): void
    {
        // Locked before any other read, so a referral written at the same moment is not missed
        // and simultaneous first deposits pay the bonus once.
        $account = $this->lock($name);
        $this->give($name, $cents, self::DEPOSIT);

        // A referral is only written down before the first deposit, so an unpaid one means this is the first.
        $referral = Referral::where('friend_id', $account->id)->whereNull('rewarded_at')->first();
        if ($referral === null) {
            return;
        }
        $referral->update(['rewarded_at' => now()]);
        $inviter = Account::findOrFail($referral->invited_by_id);
        $this->give($account->name, Referral::BONUS, "bonus, invited by $inviter->name");
        $this->give($inviter->name, Referral::BONUS, "bonus for inviting $account->name");
    }

    /** The account, held until the end of the transaction so nobody else changes it meanwhile. */
    public function lock(string $name): Account
    {
        return Account::where('name', $name)->lockForUpdate()->first() ?? throw new Refused(404, 'No such account');
    }

    /**
     * Hold several accounts until the end of the transaction, or 404 when one does not exist.
     * Always in the same order, so two requests with the same people do not block each other.
     *
     * @param  list<string>  $names
     */
    public function lockAll(array $names): void
    {
        $accounts = [];
        foreach (array_unique($names) as $name) {
            $account = $this->mustExist($name);
            $accounts[$account->id] = $account->name;
        }
        ksort($accounts);
        foreach ($accounts as $name) {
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
