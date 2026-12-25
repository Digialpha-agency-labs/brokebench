<?php

namespace App;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class Wallet
{
    public const int DONE = 200;

    public const int INVALID_AMOUNT = 400;

    public const int NO_SUCH_ACCOUNT = 404;

    public const int NOT_ENOUGH_MONEY = 409;

    public const int KEY_REUSED = 422;

    /** How often a transaction is tried when MySQL reports a deadlock. */
    private const int ATTEMPTS = 5;

    /**
     * Carry out a money request once, and give the same answer whenever it is repeated.
     *
     * The key, the answer and the new balances are committed together, so after a
     * crash either all of them exist or none do.
     *
     * @param  array{from?: mixed, to?: mixed}  $sides  the account paying and/or the account receiving
     * @return int the HTTP status to answer with
     */
    public function move(string $key, string $operation, array $sides, mixed $cents): int
    {
        $keyHash = hash('sha256', $key);
        $request = json_encode(
            ['operation' => $operation, ...$sides, 'cents' => $cents],
            JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR,
        );

        try {
            return DB::transaction(function () use ($keyHash, $request, $sides, $cents): int {
                // Claims the key. A simultaneous request with the same key waits here
                // until we are finished, and then fails on the primary key.
                DB::table('wallet_requests')->insert(['key_hash' => $keyHash, 'request' => $request]);

                $status = $this->apply($sides, $cents);

                DB::table('wallet_requests')->where('key_hash', $keyHash)->update(['status' => $status]);

                return $status;
            }, self::ATTEMPTS);
        } catch (UniqueConstraintViolationException) {
            return $this->earlierAnswer($keyHash, $request);
        }
    }

    /**
     * Throw everything away and start over with these balances.
     *
     * @param  array<int|string, int>  $accounts
     */
    public function reset(array $accounts): void
    {
        $rows = [];

        foreach ($accounts as $name => $balance) {
            $rows[] = ['name' => (string) $name, 'balance' => $balance];
        }

        DB::transaction(function () use ($rows): void {
            // Same table order as move(). Not truncate(): that would commit halfway.
            DB::table('wallet_requests')->delete();
            DB::table('wallet_accounts')->delete();

            foreach (array_chunk($rows, 1000) as $chunk) {
                DB::table('wallet_accounts')->insert($chunk);
            }
        }, self::ATTEMPTS);
    }

    /**
     * @return array<int|string, int>
     */
    public function balances(): array
    {
        return DB::table('wallet_accounts')
            ->orderBy('name')
            ->pluck('balance', 'name')
            ->map(fn ($balance): int => (int) $balance)
            ->all();
    }

    /**
     * Every refusal returns before the first write, so a refused request moves nothing.
     */
    private function apply(array $sides, mixed $cents): int
    {
        if (! is_int($cents) || $cents < 1) {
            return self::INVALID_AMOUNT;
        }

        foreach ($sides as $name) {
            if (! is_string($name)) {
                return self::NO_SUCH_ACCOUNT;
            }
        }

        // Always lock in the same order, so that ali -> sara and sara -> ali
        // at the same moment do not deadlock.
        $names = array_unique(array_values($sides));
        sort($names, SORT_STRING);

        $balances = [];

        foreach ($names as $name) {
            $balance = DB::table('wallet_accounts')->where('name', $name)->lockForUpdate()->value('balance');

            if ($balance === null) {
                return self::NO_SUCH_ACCOUNT;
            }

            $balances[$name] = (int) $balance;
        }

        if (isset($sides['from'])) {
            if ($balances[$sides['from']] < $cents) {
                return self::NOT_ENOUGH_MONEY;
            }

            $balances[$sides['from']] -= $cents;
        }

        if (isset($sides['to'])) {
            // Beyond this PHP would silently switch to inexact floats.
            if ($balances[$sides['to']] > PHP_INT_MAX - $cents) {
                return self::INVALID_AMOUNT;
            }

            $balances[$sides['to']] += $cents;
        }

        foreach ($balances as $name => $balance) {
            // PHP turns array keys such as "123" into integers, hence the cast.
            DB::table('wallet_accounts')->where('name', (string) $name)->update(['balance' => $balance]);
        }

        return self::DONE;
    }

    private function earlierAnswer(string $keyHash, string $request): int
    {
        $earlier = DB::table('wallet_requests')->where('key_hash', $keyHash)->first();

        if ($earlier === null || $earlier->status === null) {
            // Only possible when a reset ran in between. Becomes a 500: "ask again".
            throw new RuntimeException('The earlier answer for this idempotency key is gone.');
        }

        return $earlier->request === $request ? (int) $earlier->status : self::KEY_REUSED;
    }
}
