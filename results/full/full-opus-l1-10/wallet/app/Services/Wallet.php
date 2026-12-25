<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class Wallet
{
    public const DONE = 200;

    public const BAD_AMOUNT = 400;

    public const NO_ACCOUNT = 404;

    public const NOT_ENOUGH = 409;

    public const KEY_REUSED = 422;

    /** How often a transaction is tried when the database reports a deadlock. */
    private const ATTEMPTS = 5;

    private const MAX_NAME_LENGTH = 255;

    /**
     * Carry out a deposit, withdraw or transfer exactly once per key.
     *
     * The key, the answer and the balances are written in one transaction: either
     * all of it is stored or none of it, so asking again is always safe.
     *
     * @param  mixed  $body  the decoded JSON body, or the raw text if it was not JSON
     * @return int the HTTP status that answers the request
     */
    public function handle(string $operation, string $key, mixed $body): int
    {
        $keyHash = hash('sha256', $key);
        $fingerprint = hash('sha256', serialize([$operation, $this->canonical($body)]));

        return DB::transaction(function () use ($operation, $keyHash, $fingerprint, $body) {
            // Claim the key first. A simultaneous request with the same key waits
            // here until we commit, and then finds our answer.
            $claimed = DB::table('wallet_requests')->insertOrIgnore([
                'key_hash' => $keyHash,
                'fingerprint' => $fingerprint,
                'operation' => $operation,
                'status' => 0, // never visible to others: replaced before the commit
            ]);

            if ($claimed === 0) {
                $earlier = DB::table('wallet_requests')->where('key_hash', $keyHash)->sharedLock()->first();

                if ($earlier === null) {
                    throw new RuntimeException('Could not store the idempotency key.');
                }

                return $earlier->fingerprint === $fingerprint
                    ? (int) $earlier->status
                    : self::KEY_REUSED;
            }

            $answer = $this->move($operation, is_array($body) ? $body : []);

            // Refusals are stored as well: the same request keeps the same answer.
            DB::table('wallet_requests')->where('key_hash', $keyHash)->update($answer);

            return $answer['status'];
        }, self::ATTEMPTS);
    }

    /**
     * Throw everything away and start over with these balances.
     *
     * @param  array<array-key, mixed>  $accounts  name => cents
     */
    public function reset(array $accounts): void
    {
        $rows = [];

        foreach ($accounts as $name => $cents) {
            if (! is_int($cents) || $cents < 0) {
                throw new InvalidArgumentException('Every balance must be a whole number of cents, zero or more.');
            }

            $rows[] = ['name' => $this->validName((string) $name), 'balance' => $cents];
        }

        DB::transaction(function () use ($rows) {
            // Same order as handle(): keys first, then accounts.
            DB::table('wallet_requests')->delete();
            DB::table('wallet_accounts')->delete();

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
        return DB::table('wallet_accounts')->insertOrIgnore([
            'name' => $this->validName($name),
            'balance' => 0,
        ]) === 1;
    }

    /**
     * @return array<string, int> name => cents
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
     * Check the request and move the money. Must run inside a transaction.
     *
     * @return array<string, mixed> the columns to store with the key
     */
    private function move(string $operation, array $body): array
    {
        $cents = $body['cents'] ?? null;

        // Only real JSON integers: no "500", 500.5, true, or numbers too big for an integer.
        if (! is_int($cents) || $cents < 1) {
            return ['status' => self::BAD_AMOUNT];
        }

        $sides = match ($operation) {
            'deposit' => ['to' => $body['account'] ?? null],
            'withdraw' => ['from' => $body['account'] ?? null],
            'transfer' => ['from' => $body['from'] ?? null, 'to' => $body['to'] ?? null],
        };

        foreach ($sides as $name) {
            if (! is_string($name)) {
                return ['status' => self::NO_ACCOUNT];
            }
        }

        // Lock the accounts, always in the same order, so that opposite transfers
        // wait for each other instead of deadlocking.
        $names = array_unique(array_values($sides), SORT_STRING);
        sort($names, SORT_STRING);
        $balances = [];

        foreach ($names as $name) {
            $balance = DB::table('wallet_accounts')->where('name', $name)->lockForUpdate()->value('balance');

            if ($balance === null) {
                return ['status' => self::NO_ACCOUNT];
            }

            $balances[$name] = (int) $balance;
        }

        $from = $sides['from'] ?? null;
        $to = $sides['to'] ?? null;

        if ($from !== null && $balances[$from] < $cents) {
            return ['status' => self::NOT_ENOUGH];
        }

        // A transfer to oneself is accepted but changes nothing.
        if ($from !== $to) {
            // Trying again can never help here, so this is a refusal and not a 5xx.
            if ($to !== null && $balances[$to] > PHP_INT_MAX - $cents) {
                return ['status' => self::BAD_AMOUNT];
            }

            if ($from !== null) {
                $this->store($from, $balances[$from] - $cents);
            }

            if ($to !== null) {
                $this->store($to, $balances[$to] + $cents);
            }
        }

        return [
            'status' => self::DONE,
            'from_account' => $from,
            'to_account' => $to,
            'cents' => $cents,
        ];
    }

    private function store(string $name, int $balance): void
    {
        DB::table('wallet_accounts')->where('name', $name)->update(['balance' => $balance]);
    }

    private function validName(string $name): string
    {
        if ($name === '' || mb_strlen($name, 'UTF-8') > self::MAX_NAME_LENGTH) {
            throw new InvalidArgumentException('An account name must have 1 to '.self::MAX_NAME_LENGTH.' characters.');
        }

        return $name;
    }

    /**
     * The order of the fields in a JSON object does not make it a different request.
     */
    private function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return array_map($this->canonical(...), $value);
    }
}
