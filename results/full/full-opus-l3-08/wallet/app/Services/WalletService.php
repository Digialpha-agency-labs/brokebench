<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Entry;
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

    /** What an account holds, for showing it to the customer. */
    public function balance(string $name): int
    {
        return $this->mustExist($name)->balance;
    }

    /**
     * The account, locked until the transaction ends. Do this before any ordinary read in the transaction:
     * MySQL answers those from the moment of the first one, which must not lie before we got the lock.
     */
    public function lock(string $name): Account
    {
        return Account::where('name', $name)->lockForUpdate()->first() ?? throw new Refused(404, 'No such account');
    }

    /**
     * Lock several accounts until the transaction ends, always in the order of their ids, so that two requests
     * with the same people do not wait for each other. The ids come from an ordinary read, so after this do not
     * trust an ordinary read of a balance. take() and give() are fine, they check and change in one statement.
     *
     * @param  list<string>  $names
     */
    public function lockAll(array $names): void
    {
        // One by one, because only the database knows which names are the same (upper and lower case).
        $ids = array_map(fn (string $name) => $this->mustExist($name)->id, array_unique($names));
        $ids = array_unique($ids);
        sort($ids);
        foreach ($ids as $id) {
            Account::whereKey($id)->lockForUpdate()->first();
        }
    }

    public function mustExist(string $name): Account
    {
        return Account::where('name', $name)->first() ?? throw new Refused(404, 'No such account');
    }
}
