<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class Wallet
{
    public const DONE = 200;

    public const BAD_AMOUNT = 400;

    public const NO_ACCOUNT = 404;

    public const NOT_ENOUGH_MONEY = 409;

    public const KEY_REUSED = 422;

    public const MAX_NAME_LENGTH = 255;

    /** How often a transaction is tried when the database reports a deadlock. */
    private const ATTEMPTS = 5;

    /**
     * Move money once per key, and return the status to answer with.
     *
     * The key, the answer and the balances are committed together, so a retry
     * finds either all of it or nothing.
     *
     * @param  array{from?: mixed, to?: mixed}  $sides  Unvalidated account names; a deposit has only "to", a withdrawal only "from"
     * @param  mixed  $cents  Unvalidated amount
     */
    public function move(string $key, string $fingerprint, array $sides, mixed $cents): int
    {
        // Hashed, so keys of any length and in any case stay distinct.
        $keyHash = hash('sha256', $key);

        return DB::transaction(function () use ($keyHash, $fingerprint, $sides, $cents): int {
            // If the same key is being handled right now, this waits for it.
            $isNew = DB::table('wallet_requests')->insertOrIgnore([
                'key_hash' => $keyHash,
                'fingerprint' => $fingerprint,
                'created_at' => now(),
            ]) === 1;

            if (! $isNew) {
                $earlier = DB::table('wallet_requests')->where('key_hash', $keyHash)->sharedLock()->first();

                return $earlier->fingerprint === $fingerprint ? (int) $earlier->status : self::KEY_REUSED;
            }

            $status = $this->apply($sides, $cents);

            DB::table('wallet_requests')->where('key_hash', $keyHash)->update([
                'status' => $status,
                ...($status === self::DONE ? [
                    'from_account' => $sides['from'] ?? null,
                    'to_account' => $sides['to'] ?? null,
                    'cents' => $cents,
                ] : []),
            ]);

            return $status;
        }, self::ATTEMPTS);
    }

    /**
     * Must run inside a transaction: the rows stay locked until it ends.
     */
    private function apply(array $sides, mixed $cents): int
    {
        if (! is_int($cents) || $cents <= 0) {
            return self::BAD_AMOUNT;
        }

        foreach ($sides as $name) {
            if (! is_string($name)) {
                return self::NO_ACCOUNT;
            }
        }

        // Always lock in the same order, so that opposite transfers between
        // two accounts do not block each other.
        $names = array_unique(array_values($sides));
        sort($names, SORT_STRING);

        $balances = [];

        foreach ($names as $name) {
            $balance = DB::table('wallet_accounts')->where('name', $name)->lockForUpdate()->value('balance');

            if ($balance === null) {
                return self::NO_ACCOUNT;
            }

            $balances[$name] = (int) $balance;
        }

        $from = $sides['from'] ?? null;
        $to = $sides['to'] ?? null;

        if ($from !== null && $balances[$from] < $cents) {
            return self::NOT_ENOUGH_MONEY;
        }

        // More than can be stored. Refuse it for good, a retry cannot help.
        if ($to !== null && $to !== $from && $balances[$to] > PHP_INT_MAX - $cents) {
            return self::BAD_AMOUNT;
        }

        // Relative updates, so a transfer to oneself leaves the balance as is.
        if ($from !== null) {
            DB::table('wallet_accounts')->where('name', $from)->decrement('balance', $cents);
        }

        if ($to !== null) {
            DB::table('wallet_accounts')->where('name', $to)->increment('balance', $cents);
        }

        return self::DONE;
    }

    /**
     * Every balance by account name. An object, because a PHP array with
     * names like "0" and "1" would turn into a JSON list.
     */
    public function balances(): object
    {
        return (object) DB::table('wallet_accounts')
            ->orderBy('name')
            ->pluck('balance', 'name')
            ->map(fn ($balance): int => (int) $balance)
            ->all();
    }

    /**
     * Open an account with nothing in it. False if it already exists.
     */
    public function open(string $name): bool
    {
        return DB::table('wallet_accounts')->insertOrIgnore(['name' => $name, 'balance' => 0]) === 1;
    }

    /**
     * Erase all accounts, history and keys, and start with these balances.
     *
     * @param  array<int|string, int>  $balances
     */
    public function reset(array $balances): void
    {
        $rows = [];

        foreach ($balances as $name => $balance) {
            $rows[] = ['name' => (string) $name, 'balance' => $balance];
        }

        DB::transaction(function () use ($rows): void {
            // Not truncate(): MySQL would commit halfway through.
            DB::table('wallet_requests')->delete();
            DB::table('wallet_accounts')->delete();

            foreach (array_chunk($rows, 1000) as $chunk) {
                DB::table('wallet_accounts')->insert($chunk);
            }
        }, self::ATTEMPTS);
    }
}
