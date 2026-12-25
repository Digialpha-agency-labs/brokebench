<?php

namespace App\Wallet;

use Illuminate\Support\Facades\DB;

class Wallet
{
    public const DONE = 200;

    public const BAD_AMOUNT = 400;

    public const NO_ACCOUNT = 404;

    public const NOT_ENOUGH_MONEY = 409;

    public const KEY_REUSED = 422;

    public const MAX_NAME_LENGTH = 255;

    /** For each operation: which body field holds the paying and the receiving account. */
    private const ACCOUNT_FIELDS = [
        'deposit' => ['to' => 'account'],
        'withdraw' => ['from' => 'account'],
        'transfer' => ['from' => 'from', 'to' => 'to'],
    ];

    /** Deadlocks and lock timeouts are rolled back completely and tried again. */
    private const ATTEMPTS = 5;

    /**
     * Carry out a money request exactly once and return its answer.
     *
     * The key, its answer and the balances are committed together, so a repeated
     * request either finds the finished answer or nothing at all.
     *
     * @param  array<mixed>  $body  the decoded request body, not validated yet
     */
    public function handle(string $key, string $operation, array $body): int
    {
        $accounts = array_map(
            fn (string $field) => $body[$field] ?? null,
            self::ACCOUNT_FIELDS[$operation],
        );
        $cents = $body['cents'] ?? null;

        $keyHash = hash('sha256', $key);
        $fingerprint = hash('sha256', serialize([$operation, $accounts, $cents]));

        return DB::transaction(function () use ($keyHash, $fingerprint, $accounts, $cents): int {
            // Claim the key first. If another request with this key is still
            // running, the database makes us wait here until it is finished.
            $claimed = DB::table('wallet_requests')->insertOrIgnore([
                'key_hash' => $keyHash,
                'fingerprint' => $fingerprint,
            ]);

            if ($claimed === 0) {
                // A locking read always sees the latest committed answer.
                $earlier = DB::table('wallet_requests')
                    ->where('key_hash', $keyHash)
                    ->sharedLock()
                    ->first();

                return $earlier->fingerprint === $fingerprint
                    ? (int) $earlier->status
                    : self::KEY_REUSED;
            }

            $status = $this->move($accounts, $cents);

            // Refusals are remembered too: one key has one answer.
            DB::table('wallet_requests')->where('key_hash', $keyHash)->update(
                $status === self::DONE ? [
                    'status' => $status,
                    'from_account' => $accounts['from'] ?? null,
                    'to_account' => $accounts['to'] ?? null,
                    'cents' => $cents,
                ] : ['status' => $status],
            );

            return $status;
        }, self::ATTEMPTS);
    }

    /**
     * Forget everything and start over with these balances.
     *
     * @param  array<array-key, int>  $balances  cents by account name
     */
    public function reset(array $balances): void
    {
        $rows = [];

        foreach ($balances as $name => $balance) {
            $rows[] = ['name' => (string) $name, 'balance' => $balance];
        }

        DB::transaction(function () use ($rows): void {
            // Same order as handle(): keys first, then accounts.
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

    /** @return array<array-key, int> cents by account name */
    public function balances(): array
    {
        return DB::table('wallet_accounts')
            ->orderBy('name')
            ->pluck('balance', 'name')
            ->map(fn ($balance) => (int) $balance)
            ->all();
    }

    public static function isValidName(string $name): bool
    {
        return $name !== '' && mb_strlen($name, 'UTF-8') <= self::MAX_NAME_LENGTH;
    }

    /**
     * Must run inside a transaction.
     *
     * @param  array<string, mixed>  $accounts  account name by role, "from" and/or "to"
     */
    private function move(array $accounts, mixed $cents): int
    {
        if (! is_int($cents) || $cents <= 0) {
            return self::BAD_AMOUNT;
        }

        foreach ($accounts as $name) {
            if (! is_string($name)) {
                return self::NO_ACCOUNT;
            }
        }

        // Always lock in the same order, so opposite transfers do not deadlock.
        $names = array_unique($accounts, SORT_STRING);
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

        if ($from === $to) {
            return self::DONE; // To oneself: allowed, changes nothing.
        }

        // The balance would no longer fit in a whole number.
        if ($to !== null && $balances[$to] > PHP_INT_MAX - $cents) {
            return self::BAD_AMOUNT;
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
