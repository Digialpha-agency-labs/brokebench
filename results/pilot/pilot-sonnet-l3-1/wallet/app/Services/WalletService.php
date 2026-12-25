<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Entry;
use App\Models\Payout;
use App\Support\Refused;

class WalletService
{
    private const REFERRAL_BONUS = 500;

    /** Write down who invited a friend. */
    public function invite(string $friend, string $inviter): void
    {
        $from = $this->mustExist($inviter);
        // The lock makes a deposit or a second invitation of this friend wait until we are done.
        $to = Account::where('name', $friend)->lockForUpdate()->first() ?? throw new Refused(404, 'No such account');

        // Compare ids: the database takes "Ali" and "ali" for the same account.
        if ($to->id === $from->id) {
            throw new Refused(409, 'Nobody can invite themselves');
        }
        if ($to->invited_by !== null) {
            throw new Refused(409, 'This friend was invited already');
        }
        // A locking read sees deposits committed after this transaction began.
        if (Entry::where('account', $friend)->where('reason', 'deposit')->sharedLock()->first() !== null) {
            throw new Refused(409, 'This friend has put money in before');
        }
        $to->update(['invited_by' => $from->id]);
    }

    /** After a deposit: pay the bonus to both, if this friend was invited and it is not paid yet. */
    public function payReferralBonus(string $name): void
    {
        $friend = Account::where('name', $name)->lockForUpdate()->firstOrFail();
        if ($friend->invited_by === null || $friend->bonus_paid) {
            return;
        }
        $inviter = Account::findOrFail($friend->invited_by);

        $friend->update(['bonus_paid' => true]);
        $this->give($friend->name, self::REFERRAL_BONUS, "bonus, invited by {$inviter->name}");
        $this->give($inviter->name, self::REFERRAL_BONUS, "bonus for inviting {$friend->name}");
    }

    /**
     * Must run in a transaction: a refusal on any line has to undo the earlier ones.
     *
     * @param  list<array{to: string, cents: int}>  $lines
     */
    public function payOut(string $from, array $lines, string $payout): void
    {
        $paid = array_map(fn (array $line) => [$this->mustExist($line['to']), $line['cents']], $lines);
        // Everybody is credited in the same order, so that two payouts to the same people do not deadlock.
        usort($paid, fn (array $a, array $b) => $a[0]->id <=> $b[0]->id);

        // All money is taken before any is given: a payer who is in the list cannot spend their own line.
        foreach ($paid as [$to, $cents]) {
            $this->take($from, $cents, "payout $payout to {$to->name}");
        }
        foreach ($paid as [$to, $cents]) {
            $this->give($to->name, $cents, "payout $payout from $from");
        }
    }

    /** Must run in a transaction: if one of the list cannot give back, nobody does. */
    public function takeBack(Payout $payout): void
    {
        $lines = $this->paidLines($payout);
        // All money is taken before any is given back: a payer who is in the list needs their own line too.
        foreach ($lines as [$to, $cents]) {
            $this->take($to, $cents, "cancel of payout {$payout->name}, to {$payout->account}");
        }
        foreach ($lines as [$to, $cents]) {
            $this->give($payout->account, $cents, "cancel of payout {$payout->name}, from $to");
        }
    }

    /**
     * Who got what, read from the payer's book: it is there for every payout, however old.
     *
     * @return list<array{string, int}>
     */
    private function paidLines(Payout $payout): array
    {
        $prefix = "payout {$payout->name} to ";
        $entries = Entry::where('account', $payout->account)
            ->where('cents', '<', 0)
            ->where('reason', 'like', addcslashes($prefix, '\\%_').'%')
            ->orderBy('id')
            ->get();

        $lines = [];
        foreach ($entries as $entry) {
            $to = substr($entry->reason, strlen($prefix));
            // "payout A to " also begins the lines of a payout named "A to B": there the rest is no account.
            if (Account::where('name', $to)->value('name') === $to) {
                $lines[] = [$to, -$entry->cents];
            }
        }

        return $lines;
    }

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
