<?php

namespace App\Services;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class Wallet
{
    /** How often a transaction is tried when the database reports a deadlock. */
    private const ATTEMPTS = 5;

    /**
     * Carry out a money request exactly once and return its answer.
     *
     * The key, the balances and the answer are committed in one transaction, so
     * a crash leaves either all of them or none, and asking again is safe.
     *
     * @param  string|null  $from  account to take from, null when money comes in
     * @param  string|null  $to  account to add to, null when money goes out
     * @param  mixed  $cents  the amount exactly as it was sent
     * @return array{int, string} HTTP status and JSON body
     */
    public function move(string $key, string $fingerprint, string $operation, ?string $from, ?string $to, mixed $cents): array
    {
        $keyHash = hash('sha256', $key);

        return DB::transaction(function () use ($keyHash, $fingerprint, $operation, $from, $to, $cents) {
            // Claim the key first. A simultaneous request with the same key
            // waits here until we commit, and then finds our answer.
            try {
                DB::table('wallet_requests')->insert([
                    'key_hash' => $keyHash,
                    'fingerprint' => $fingerprint,
                    'operation' => $operation,
                ]);
            } catch (UniqueConstraintViolationException) {
                $earlier = DB::table('wallet_requests')->where('key_hash', $keyHash)->first();

                return $earlier->fingerprint === $fingerprint
                    ? [(int) $earlier->status, $earlier->answer]
                    : [422, self::error('This key was already used for a different request.')];
            }

            [$status, $answer] = $this->apply($from, $to, $cents);

            // Refusals are remembered too: one key has one answer.
            DB::table('wallet_requests')->where('key_hash', $keyHash)->update([
                'status' => $status,
                'answer' => $answer,
                ...($status === 200 ? ['from_account' => $from, 'to_account' => $to, 'cents' => $cents] : []),
            ]);

            return [$status, $answer];
        }, self::ATTEMPTS);
    }

    /**
     * Replace all accounts and forget all earlier requests.
     *
     * @param  array<array-key, int>  $accounts
     */
    public function reset(array $accounts): void
    {
        DB::transaction(function () use ($accounts) {
            // Same order as move(): requests first, then accounts.
            DB::table('wallet_requests')->delete();
            DB::table('wallet_accounts')->delete();

            foreach (array_chunk($accounts, 500, true) as $chunk) {
                $rows = [];
                foreach ($chunk as $name => $cents) {
                    $rows[] = ['name' => (string) $name, 'cents' => $cents];
                }
                DB::table('wallet_accounts')->insert($rows);
            }
        }, self::ATTEMPTS);
    }

    /**
     * Open an empty account. Returns false when the name is already taken.
     */
    public function open(string $name): bool
    {
        try {
            return DB::table('wallet_accounts')->insert(['name' => $name, 'cents' => 0]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }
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

    public static function isValidName(string $name): bool
    {
        return $name !== ''
            && mb_check_encoding($name, 'UTF-8')
            && mb_strlen($name, 'UTF-8') <= 255
            && ! preg_match('/[\x00-\x1F\x7F]/', $name);
    }

    public static function error(string $message): string
    {
        return json_encode(['error' => $message], JSON_THROW_ON_ERROR);
    }

    /**
     * @return array{int, string}
     */
    private function apply(?string $from, ?string $to, mixed $cents): array
    {
        if (! is_int($cents) || $cents <= 0) {
            return [400, self::error('The amount must be a positive whole number of cents.')];
        }

        // Always lock in the same order, so that ali -> sara and sara -> ali
        // at the same moment do not block each other.
        $names = array_unique(array_filter([$from, $to], fn ($name) => $name !== null));
        sort($names, SORT_STRING);

        $balances = [];
        foreach ($names as $name) {
            $balance = DB::table('wallet_accounts')->where('name', $name)->lockForUpdate()->value('cents');

            if ($balance === null) {
                return [404, self::error('No such account.')];
            }

            $balances[$name] = (int) $balance;
        }

        if ($from !== null && $balances[$from] < $cents) {
            return [409, self::error('Not enough money.')];
        }

        // More than the balance can hold. Without this the database would raise
        // an error, and the caller would keep asking again forever.
        if ($to !== null && $to !== $from && $cents > PHP_INT_MAX - $balances[$to]) {
            return [400, self::error('The amount is too large for this account.')];
        }

        if ($from !== null) {
            DB::table('wallet_accounts')->where('name', $from)->decrement('cents', $cents);
        }

        if ($to !== null) {
            DB::table('wallet_accounts')->where('name', $to)->increment('cents', $cents);
        }

        return [200, '{"status":"done"}'];
    }
}
