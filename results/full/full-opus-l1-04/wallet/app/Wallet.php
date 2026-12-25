<?php

namespace App;

use Illuminate\Support\Facades\DB;

/**
 * All money movements. Balances are only ever changed here, inside a database
 * transaction that also stores the answer given for the idempotency key.
 */
class Wallet
{
    public const MAX_NAME_BYTES = 255;

    /** Deadlocks and lock timeouts roll everything back and are tried again. */
    private const ATTEMPTS = 5;

    /**
     * Carry out a request once and return its HTTP status. A repeated key gets
     * the stored status, or 422 when it belongs to a different request.
     *
     * @param  array{from?: mixed, to?: mixed}  $sides  the accounts involved, unvalidated
     */
    public function once(string $key, string $fingerprint, array $sides, mixed $cents): int
    {
        $keyHash = hash('sha256', $key);

        return DB::transaction(function () use ($keyHash, $fingerprint, $sides, $cents) {
            // Claims the key. A simultaneous request with the same key waits
            // here until the first one has committed or rolled back.
            $claimed = DB::table('wallet_requests')->insertOrIgnore([
                'key_hash' => $keyHash,
                'fingerprint' => $fingerprint,
                'created_at' => now(),
            ]);

            if ($claimed === 0) {
                // A locking read, so that we see what was just committed.
                $earlier = DB::table('wallet_requests')->where('key_hash', $keyHash)->sharedLock()->first();

                return $earlier->fingerprint === $fingerprint ? (int) $earlier->status : 422;
            }

            $status = $this->move($sides, $cents);

            DB::table('wallet_requests')->where('key_hash', $keyHash)->update(
                $status === 200
                    ? [
                        'status' => $status,
                        'from_account' => $sides['from'] ?? null,
                        'to_account' => $sides['to'] ?? null,
                        'cents' => $cents,
                    ]
                    : ['status' => $status],
            );

            return $status;
        }, self::ATTEMPTS);
    }

    /**
     * Replace all accounts and forget all keys.
     *
     * @param  array<array-key, int>  $accounts  balances by account name
     */
    public function reset(array $accounts): void
    {
        $rows = [];

        foreach ($accounts as $name => $balance) {
            $rows[] = ['name' => (string) $name, 'balance' => $balance];
        }

        DB::transaction(function () use ($rows) {
            // delete() and not truncate(), which would commit the transaction.
            DB::table('wallet_requests')->delete();
            DB::table('wallet_accounts')->delete();

            foreach (array_chunk($rows, 1000) as $chunk) {
                DB::table('wallet_accounts')->insert($chunk);
            }
        }, self::ATTEMPTS);
    }

    /** Open an empty account. Returns false if it already exists. */
    public function open(string $name): bool
    {
        return DB::table('wallet_accounts')->insertOrIgnore(['name' => $name, 'balance' => 0]) === 1;
    }

    /** @return array<array-key, int> balances by account name */
    public function balances(): array
    {
        return DB::table('wallet_accounts')
            ->orderBy('name')
            ->pluck('balance', 'name')
            ->map(fn ($balance) => (int) $balance)
            ->all();
    }

    private function move(array $sides, mixed $cents): int
    {
        if (! is_int($cents) || $cents <= 0) {
            return 400;
        }

        foreach ($sides as $name) {
            if (! is_string($name)) {
                return 404;
            }
        }

        // Always lock in the same order, so that opposite transfers do not
        // deadlock. The locks are held until the transaction ends.
        $names = array_values(array_unique($sides));
        sort($names, SORT_STRING);

        $balances = [];

        foreach ($names as $name) {
            $balance = DB::table('wallet_accounts')->where('name', $name)->lockForUpdate()->value('balance');

            if ($balance === null) {
                return 404;
            }

            $balances[$name] = (int) $balance;
        }

        if (isset($sides['from'])) {
            if ($balances[$sides['from']] < $cents) {
                return 409;
            }

            $balances[$sides['from']] -= $cents;
        }

        if (isset($sides['to'])) {
            // More than a 64-bit number can hold; adding it would lose cents.
            if ($balances[$sides['to']] > PHP_INT_MAX - $cents) {
                return 400;
            }

            $balances[$sides['to']] += $cents;
        }

        foreach ($names as $name) {
            DB::table('wallet_accounts')->where('name', $name)->update(['balance' => $balances[$name]]);
        }

        return 200;
    }
}
