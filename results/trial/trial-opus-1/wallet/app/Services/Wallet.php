<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use RuntimeException;

class Wallet
{
    public const MAX_NAME_BYTES = 255;

    public const DONE = 200;

    public const BAD_AMOUNT = 400;

    public const NO_ACCOUNT = 404;

    public const NOT_ENOUGH_MONEY = 409;

    public const KEY_REUSED = 422;

    /** How often a transaction is tried when MySQL reports a deadlock. */
    private const ATTEMPTS = 5;

    /**
     * Handle one request exactly once and return its HTTP status.
     *
     * The key, the balances and the answer are saved in a single transaction:
     * either all of it happened or none of it did. The parameters are the raw
     * values from the request, so that refusals are remembered as well.
     *
     * @param  array<string, mixed>  $accounts  "from" and/or "to"
     */
    public function move(string $key, string $action, array $accounts, mixed $cents): int
    {
        $keyHash = hash('sha256', $key);
        $requestHash = hash('sha256', serialize([$action, $accounts, $cents]));

        return DB::transaction(function () use ($keyHash, $requestHash, $accounts, $cents) {
            // The primary key makes a simultaneous request with the same key
            // wait here until the first one has committed or rolled back.
            $isNew = DB::table('wallet_requests')->insertOrIgnore([
                'key_hash' => $keyHash,
                'request_hash' => $requestHash,
            ]);

            if (! $isNew) {
                return $this->earlierAnswer($keyHash, $requestHash);
            }

            $status = $this->apply($accounts, $cents);

            DB::table('wallet_requests')->where('key_hash', $keyHash)->update(
                ['status' => $status] + ($status === self::DONE ? [
                    'from_account' => $accounts['from'] ?? null,
                    'to_account' => $accounts['to'] ?? null,
                    'cents' => $cents,
                ] : [])
            );

            return $status;
        }, self::ATTEMPTS);
    }

    /**
     * Throw everything away, used keys included, and start with these balances.
     *
     * @param  array<array-key, int>  $balances
     */
    public function reset(array $balances): void
    {
        $rows = [];

        foreach ($balances as $name => $cents) {
            $rows[] = ['name' => (string) $name, 'cents' => $cents];
        }

        DB::transaction(function () use ($rows) {
            // Not truncate(): MySQL would commit the transaction halfway.
            DB::table('wallet_requests')->delete();
            DB::table('wallet_accounts')->delete();

            foreach (array_chunk($rows, 1000) as $chunk) {
                DB::table('wallet_accounts')->insert($chunk);
            }
        }, self::ATTEMPTS);
    }

    /**
     * Open an empty account. Returns false when it already exists.
     */
    public function open(string $name): bool
    {
        return DB::table('wallet_accounts')->insertOrIgnore(['name' => $name, 'cents' => 0]) === 1;
    }

    /**
     * @return array<array-key, int>
     */
    public function balances(): array
    {
        return DB::table('wallet_accounts')
            ->orderBy('name')
            ->pluck('cents', 'name')
            ->map(fn ($cents) => (int) $cents)
            ->all();
    }

    private function earlierAnswer(string $keyHash, string $requestHash): int
    {
        // A locking read always sees the latest committed row.
        $earlier = DB::table('wallet_requests')->where('key_hash', $keyHash)->sharedLock()->first();

        if ($earlier === null || $earlier->status === null) {
            throw new RuntimeException('The earlier answer for this idempotency key could not be read.');
        }

        return $earlier->request_hash === $requestHash ? (int) $earlier->status : self::KEY_REUSED;
    }

    /**
     * @param  array<string, mixed>  $accounts
     */
    private function apply(array $accounts, mixed $cents): int
    {
        if (! is_int($cents) || $cents < 1) {
            return self::BAD_AMOUNT;
        }

        foreach ($accounts as $name) {
            if (! is_string($name)) {
                return self::NO_ACCOUNT;
            }
        }

        // Always lock in the same order, so that two opposite transfers
        // do not wait for each other.
        $names = array_unique(array_values($accounts));
        sort($names, SORT_STRING);
        $balances = [];

        foreach ($names as $name) {
            $balance = DB::table('wallet_accounts')->where('name', $name)->lockForUpdate()->value('cents');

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

        // More than the balance can hold. Without this it would be an endless 500.
        if ($to !== null && $to !== $from && $balances[$to] > PHP_INT_MAX - $cents) {
            return self::BAD_AMOUNT;
        }

        // Relative updates, so a transfer to oneself changes nothing.
        if ($from !== null) {
            DB::table('wallet_accounts')->where('name', $from)->decrement('cents', $cents);
        }

        if ($to !== null) {
            DB::table('wallet_accounts')->where('name', $to)->increment('cents', $cents);
        }

        return self::DONE;
    }
}
