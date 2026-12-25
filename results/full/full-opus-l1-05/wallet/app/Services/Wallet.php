<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class Wallet
{
    public const DONE = 200;

    public const INVALID_AMOUNT = 400;

    public const NO_SUCH_ACCOUNT = 404;

    public const NOT_ENOUGH_MONEY = 409;

    public const KEY_REUSED = 422;

    public const MAX_NAME_BYTES = 255;

    /** How often a transaction is tried when it runs into a deadlock. */
    private const ATTEMPTS = 5;

    /**
     * Take money from the accounts in $from and give it to the accounts in $to.
     *
     * A deposit has no $from, a withdrawal has no $to. The values come straight
     * from the request and are checked here, so that a refusal is remembered
     * under its key like any other answer.
     *
     * The key, the balances and the answer are committed together or not at all.
     *
     * @param  list<mixed>  $from
     * @param  list<mixed>  $to
     * @return int the HTTP status that answers the request
     */
    public function move(string $key, array $from, array $to, mixed $cents): int
    {
        $keyHash = hash('sha256', $key);
        $requestHash = hash('sha256', serialize([$from, $to, $cents]));

        return DB::transaction(function () use ($keyHash, $requestHash, $from, $to, $cents) {
            // If another request with this key is in progress, this waits until it is finished.
            $claimed = DB::table('wallet_requests')->insertOrIgnore([
                'key_hash' => $keyHash,
                'request_hash' => $requestHash,
            ]);

            if ($claimed === 0) {
                // A locking read, because it always sees the latest committed row.
                $earlier = DB::table('wallet_requests')
                    ->where('key_hash', $keyHash)
                    ->sharedLock()
                    ->sole();

                return $earlier->request_hash === $requestHash
                    ? (int) $earlier->status
                    : self::KEY_REUSED;
            }

            $status = $this->settle($from, $to, $cents);

            DB::table('wallet_requests')
                ->where('key_hash', $keyHash)
                ->update(['status' => $status]);

            return $status;
        }, self::ATTEMPTS);
    }

    /**
     * Throw everything away and start over with the given balances.
     *
     * @param  array<array-key, int>  $accounts
     */
    public function reset(array $accounts): void
    {
        $rows = [];

        foreach ($accounts as $name => $balance) {
            $rows[] = ['name' => (string) $name, 'balance' => $balance];
        }

        DB::transaction(function () use ($rows) {
            // Same order as move(): keys first, then accounts. No truncate, it would commit.
            DB::table('wallet_requests')->delete();
            DB::table('wallet_accounts')->delete();

            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('wallet_accounts')->insert($chunk);
            }
        }, self::ATTEMPTS);
    }

    /**
     * @return array<array-key, int> balance by account name
     */
    public function balances(): array
    {
        // One single query, so a transfer is seen completely or not at all.
        return DB::table('wallet_accounts')
            ->orderBy('name')
            ->pluck('balance', 'name')
            ->map(fn ($balance) => (int) $balance)
            ->all();
    }

    /**
     * Must run inside a transaction. Changes balances only when it returns DONE.
     *
     * @param  list<mixed>  $from
     * @param  list<mixed>  $to
     */
    private function settle(array $from, array $to, mixed $cents): int
    {
        if (! is_int($cents) || $cents < 1) {
            return self::INVALID_AMOUNT;
        }

        $names = [...$from, ...$to];

        foreach ($names as $name) {
            if (! is_string($name)) {
                return self::NO_SUCH_ACCOUNT;
            }
        }

        // Always lock in the same order, so opposite transfers do not block each other.
        $names = array_unique($names);
        sort($names, SORT_STRING);

        $balances = [];

        foreach ($names as $name) {
            $balance = DB::table('wallet_accounts')
                ->where('name', $name)
                ->lockForUpdate()
                ->value('balance');

            if ($balance === null) {
                return self::NO_SUCH_ACCOUNT;
            }

            $balances[$name] = (int) $balance;
        }

        foreach ($from as $name) {
            if ($balances[$name] < $cents) {
                return self::NOT_ENOUGH_MONEY;
            }

            $balances[$name] -= $cents;
        }

        foreach ($to as $name) {
            // More than an account can hold; past this point PHP would start rounding.
            if ($balances[$name] > PHP_INT_MAX - $cents) {
                return self::INVALID_AMOUNT;
            }

            $balances[$name] += $cents;
        }

        foreach ($names as $name) {
            DB::table('wallet_accounts')
                ->where('name', $name)
                ->update(['balance' => $balances[$name]]);
        }

        return self::DONE;
    }
}
