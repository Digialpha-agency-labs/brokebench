<?php

namespace App;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class Wallet
{
    public const DONE = 200;

    public const BAD_AMOUNT = 400;

    public const NO_ACCOUNT = 404;

    public const NOT_ENOUGH = 409;

    public const KEY_REUSED = 422;

    /** How often a transaction is tried when MySQL reports a deadlock. */
    private const ATTEMPTS = 5;

    /**
     * Handle a money request exactly once and return its status.
     *
     * The money and the answer are saved in one transaction, so a key is
     * recorded if and only if its request has taken effect. Refusals are
     * recorded too: asking again must give the same answer.
     *
     * @param  array{from?: mixed, to?: mixed}  $parties  as sent by the client
     */
    public function handle(string $key, string $action, array $parties, mixed $cents): int
    {
        $keyHash = hash('sha256', $key);
        $requestHash = hash('sha256', serialize([$action, $parties, $cents]));

        $answer = $this->earlierAnswer($keyHash, $requestHash);

        if ($answer !== null) {
            return $answer;
        }

        try {
            return DB::transaction(function () use ($keyHash, $requestHash, $action, $parties, $cents) {
                $status = $this->move($parties, $cents);
                $done = $status === self::DONE;

                DB::table('wallet_requests')->insert([
                    'key_hash' => $keyHash,
                    'request_hash' => $requestHash,
                    'action' => $action,
                    'status' => $status,
                    'from_account' => $done ? $parties['from'] ?? null : null,
                    'to_account' => $done ? $parties['to'] ?? null : null,
                    'cents' => $done ? $cents : null,
                ]);

                return $status;
            }, self::ATTEMPTS);
        } catch (UniqueConstraintViolationException $e) {
            // The same key was handled at the same moment by another process and
            // it won. Our own movement is rolled back; give the winner's answer.
            return $this->earlierAnswer($keyHash, $requestHash) ?? throw $e;
        }
    }

    /**
     * @return array<string, int>
     */
    public function balances(): array
    {
        return DB::table('wallet_accounts')
            ->orderBy('name')
            ->pluck('balance_cents', 'name')
            ->map(fn ($cents) => (int) $cents)
            ->all();
    }

    /**
     * Throw everything away and start over with these balances.
     *
     * @param  array<string, int>  $balances
     */
    public function reset(array $balances): void
    {
        $rows = [];

        foreach ($balances as $name => $cents) {
            $rows[] = ['name' => (string) $name, 'balance_cents' => $cents];
        }

        DB::transaction(function () use ($rows) {
            // Accounts first, the same order in which handle() takes its locks.
            DB::table('wallet_accounts')->delete();
            DB::table('wallet_requests')->delete();

            foreach (array_chunk($rows, 1000) as $chunk) {
                DB::table('wallet_accounts')->insert($chunk);
            }
        }, self::ATTEMPTS);
    }

    /**
     * Open an empty account. Returns false if it already exists.
     */
    public function open(string $name): bool
    {
        try {
            return DB::table('wallet_accounts')->insert(['name' => $name, 'balance_cents' => 0]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }

    private function earlierAnswer(string $keyHash, string $requestHash): ?int
    {
        $earlier = DB::table('wallet_requests')->where('key_hash', $keyHash)->first();

        if ($earlier === null) {
            return null;
        }

        return $earlier->request_hash === $requestHash ? (int) $earlier->status : self::KEY_REUSED;
    }

    /**
     * Must run inside a transaction.
     */
    private function move(array $parties, mixed $cents): int
    {
        if (! is_int($cents) || $cents < 1) {
            return self::BAD_AMOUNT;
        }

        foreach ($parties as $name) {
            if (! is_string($name)) {
                return self::NO_ACCOUNT;
            }
        }

        // Lock one by one in a fixed order, so that ali -> sara and
        // sara -> ali at the same time do not wait for each other.
        $names = array_unique(array_values($parties));
        sort($names, SORT_STRING);
        $balances = [];

        foreach ($names as $name) {
            $account = DB::table('wallet_accounts')->where('name', $name)->lockForUpdate()->first();

            if ($account === null) {
                return self::NO_ACCOUNT;
            }

            $balances[$name] = (int) $account->balance_cents;
        }

        if (isset($parties['from'])) {
            if ($balances[$parties['from']] < $cents) {
                return self::NOT_ENOUGH;
            }

            $balances[$parties['from']] -= $cents;
        }

        if (isset($parties['to'])) {
            // More than an integer can hold.
            if ($balances[$parties['to']] > PHP_INT_MAX - $cents) {
                return self::BAD_AMOUNT;
            }

            $balances[$parties['to']] += $cents;
        }

        foreach ($balances as $name => $balance) {
            // PHP turns array keys like "123" into integers; MySQL would then
            // compare names as numbers, hence the cast.
            DB::table('wallet_accounts')->where('name', (string) $name)->update(['balance_cents' => $balance]);
        }

        return self::DONE;
    }
}
