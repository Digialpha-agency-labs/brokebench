<?php

namespace App\Services;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Moves money between accounts.
 *
 * Every movement runs in one database transaction that holds the idempotency
 * key, the balances and the answer. Either all of it is stored or none of it,
 * so after a crash the same key can safely be sent again.
 */
class Wallet
{
    public const DONE = 200;

    public const INVALID_AMOUNT = 400;

    public const NO_SUCH_ACCOUNT = 404;

    public const NOT_ENOUGH_MONEY = 409;

    public const KEY_REUSED = 422;

    public const MAX_NAME_LENGTH = 255;

    /** How often a transaction is tried when MySQL reports a deadlock. */
    private const ATTEMPTS = 5;

    /**
     * Carry out a request once, or repeat the answer it got before.
     *
     * $from, $to and $cents are the raw values that were sent and may be
     * anything. The operation alone decides which sides are needed.
     *
     * @param  'deposit'|'withdraw'|'transfer'  $operation
     * @return int One of the status constants
     */
    public function move(string $key, string $fingerprint, string $operation, mixed $from, mixed $to, mixed $cents): int
    {
        // Hashed, so that keys of any length or content are compared exactly.
        $keyHash = hash('sha256', $key);

        return DB::transaction(function () use ($keyHash, $fingerprint, $operation, $from, $to, $cents) {
            // Claims the key, or locks the row of whoever claimed it earlier.
            // A second request with this key waits here until the first is done.
            DB::table('wallet_requests')->upsert([[
                'key_hash' => $keyHash,
                'fingerprint' => $fingerprint,
                'operation' => $operation,
                'created_at' => now(),
            ]], ['key_hash'], ['key_hash']);

            $request = DB::table('wallet_requests')->where('key_hash', $keyHash)->lockForUpdate()->first();

            // Rows are only ever committed with a status, so a status means the
            // key was used before and no status means we have just claimed it.
            if ($request->status !== null) {
                return $request->fingerprint === $fingerprint ? (int) $request->status : self::KEY_REUSED;
            }

            $status = $this->apply($operation, $from, $to, $cents);

            $outcome = ['status' => $status];

            if ($status === self::DONE) {
                $outcome += [
                    'from_account' => $from,
                    'to_account' => $to,
                    'cents' => $cents,
                ];
            }

            DB::table('wallet_requests')->where('key_hash', $keyHash)->update($outcome);

            return $status;
        }, self::ATTEMPTS);
    }

    /**
     * @return array<array-key, int> Balance in cents by account name
     */
    public function balances(): array
    {
        return DB::table('wallet_accounts')
            ->orderBy('name')
            ->pluck('balance', 'name')
            ->map(fn ($balance) => (int) $balance)
            ->all();
    }

    /**
     * Open an empty account. Returns false if it already exists.
     */
    public function open(string $name): bool
    {
        try {
            return DB::table('wallet_accounts')->insert(['name' => $name, 'balance' => 0]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }

    /**
     * Throw everything away, used keys included, and start with these balances.
     *
     * @param  array<array-key, int>  $balances
     */
    public function reset(array $balances): void
    {
        $rows = [];

        foreach ($balances as $name => $balance) {
            // PHP turns a key like "123" into a number.
            $rows[] = ['name' => (string) $name, 'balance' => $balance];
        }

        DB::transaction(function () use ($rows) {
            // Not truncate(): MySQL would commit halfway through.
            DB::table('wallet_requests')->delete();
            DB::table('wallet_accounts')->delete();

            foreach (array_chunk($rows, 1000) as $chunk) {
                DB::table('wallet_accounts')->insert($chunk);
            }
        }, self::ATTEMPTS);
    }

    private function apply(string $operation, mixed $from, mixed $to, mixed $cents): int
    {
        if (! is_int($cents) || $cents <= 0) {
            return self::INVALID_AMOUNT;
        }

        $sides = match ($operation) {
            'deposit' => [$to],
            'withdraw' => [$from],
            'transfer' => [$from, $to],
        };

        $names = [];

        foreach ($sides as $name) {
            if (! is_string($name)) {
                return self::NO_SUCH_ACCOUNT;
            }

            $names[] = $name;
        }

        // Always lock in the same order, so that two transfers in opposite
        // directions do not block each other.
        $names = array_unique($names, SORT_STRING);
        sort($names, SORT_STRING);

        $balances = [];

        foreach ($names as $name) {
            $balance = DB::table('wallet_accounts')->where('name', $name)->lockForUpdate()->value('balance');

            if ($balance === null) {
                return self::NO_SUCH_ACCOUNT;
            }

            $balances[$name] = (int) $balance;
        }

        // One side after the other on the same array, so a transfer from an
        // account to itself ends where it started.
        if ($operation !== 'deposit') {
            if ($balances[$from] < $cents) {
                return self::NOT_ENOUGH_MONEY;
            }

            $balances[$from] -= $cents;
        }

        if ($operation !== 'withdraw') {
            // More than a 64-bit number can hold.
            if ($balances[$to] > PHP_INT_MAX - $cents) {
                return self::INVALID_AMOUNT;
            }

            $balances[$to] += $cents;
        }

        foreach ($names as $name) {
            DB::table('wallet_accounts')->where('name', $name)->update(['balance' => $balances[$name]]);
        }

        return self::DONE;
    }
}
