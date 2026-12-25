<?php

namespace App;

use Illuminate\Support\Facades\DB;

class Wallet
{
    public const DONE = 200;

    public const INVALID = 400;

    public const NO_ACCOUNT = 404;

    public const NOT_ENOUGH_MONEY = 409;

    public const KEY_REUSED = 422;

    /** Longest account name, in bytes. Matches the column. */
    public const MAX_NAME_LENGTH = 255;

    /** How often a transaction is tried when the database reports a deadlock. */
    private const ATTEMPTS = 5;

    /**
     * Carry out a request exactly once and return its status.
     *
     * The key, its answer and the money are written in one transaction, so
     * either all of them are stored or none. Refusals are stored as well: a
     * repeated request gets its first answer, even if it could succeed by now.
     *
     * $accounts holds the values as they were sent, so they can be of any type:
     * ['to' => ...], ['from' => ...] or both.
     *
     * @param  array{from?: mixed, to?: mixed}  $accounts
     */
    public function move(string $key, string $operation, array $accounts, mixed $cents): int
    {
        $keyHash = hash('sha256', $key);
        $requestHash = hash('sha256', serialize([$operation, $accounts, $cents]));

        return DB::transaction(function () use ($keyHash, $requestHash, $operation, $accounts, $cents) {
            // Claim the key first. If the same key is being handled right now,
            // this waits until that request has finished.
            $claimed = DB::table('wallet_requests')->insertOrIgnore([
                'key_hash' => $keyHash,
                'request_hash' => $requestHash,
                'operation' => $operation,
                'status' => 0,
            ]);

            if ($claimed === 0) {
                $earlier = DB::table('wallet_requests')->where('key_hash', $keyHash)->sharedLock()->first();

                return $earlier->request_hash === $requestHash ? (int) $earlier->status : self::KEY_REUSED;
            }

            $status = $this->apply($accounts, $cents);

            $answer = ['status' => $status];

            if ($status === self::DONE) {
                $answer += [
                    'from_account' => $accounts['from'] ?? null,
                    'to_account' => $accounts['to'] ?? null,
                    'cents' => $cents,
                ];
            }

            DB::table('wallet_requests')->where('key_hash', $keyHash)->update($answer);

            return $status;
        }, self::ATTEMPTS);
    }

    /**
     * Every balance, by account name.
     *
     * @return array<int|string, int>
     */
    public function balances(): array
    {
        $balances = [];

        foreach (DB::table('wallet_accounts')->orderBy('name')->get() as $account) {
            $balances[$account->name] = (int) $account->balance;
        }

        return $balances;
    }

    /**
     * Open an empty account. Returns false if it already exists.
     */
    public function open(string $name): bool
    {
        return DB::table('wallet_accounts')->insertOrIgnore(['name' => $name, 'balance' => 0]) === 1;
    }

    /**
     * Forget all accounts and all keys, and start over with these balances.
     *
     * @param  array<int|string, int>  $balances
     */
    public function reset(array $balances): void
    {
        $rows = [];

        foreach ($balances as $name => $balance) {
            $rows[] = ['name' => (string) $name, 'balance' => $balance];
        }

        DB::transaction(function () use ($rows) {
            // Same table order as move(). No truncate: MySQL would commit early.
            DB::table('wallet_requests')->delete();
            DB::table('wallet_accounts')->delete();

            foreach (array_chunk($rows, 1000) as $chunk) {
                DB::table('wallet_accounts')->insert($chunk);
            }
        }, self::ATTEMPTS);
    }

    /**
     * Check the request and move the money. Must run inside a transaction.
     */
    private function apply(array $accounts, mixed $cents): int
    {
        // Integers only: 5.5, 5.0, "5" and numbers too big for an integer are refused.
        if (! is_int($cents) || $cents <= 0) {
            return self::INVALID;
        }

        foreach ($accounts as $name) {
            if (! is_string($name)) {
                return self::NO_ACCOUNT;
            }
        }

        // Always lock in the same order, so that ali -> sara and sara -> ali
        // at the same moment do not block each other.
        $names = array_unique(array_values($accounts), SORT_STRING);
        sort($names, SORT_STRING);

        $balances = [];

        foreach ($names as $name) {
            $balance = DB::table('wallet_accounts')->where('name', $name)->lockForUpdate()->value('balance');

            if ($balance === null) {
                return self::NO_ACCOUNT;
            }

            $balances[$name] = (int) $balance;
        }

        $from = $accounts['from'] ?? null;
        $to = $accounts['to'] ?? null;

        if ($from !== null && $balances[$from] < $cents) {
            return self::NOT_ENOUGH_MONEY;
        }

        // A transfer to the same account changes nothing.
        if ($from === $to) {
            return self::DONE;
        }

        // The balance would no longer fit in an integer.
        if ($to !== null && $balances[$to] > PHP_INT_MAX - $cents) {
            return self::INVALID;
        }

        if ($from !== null) {
            DB::table('wallet_accounts')->where('name', $from)->decrement('balance', $cents);
        }

        if ($to !== null) {
            DB::table('wallet_accounts')->where('name', $to)->increment('balance', $cents);
        }

        return self::DONE;
    }
}
