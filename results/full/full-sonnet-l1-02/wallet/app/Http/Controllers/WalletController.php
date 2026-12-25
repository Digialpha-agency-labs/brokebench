<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use stdClass;

class WalletController extends Controller
{
    private const MESSAGES = [
        200 => 'Done',
        400 => 'Invalid request',
        404 => 'No such account',
        409 => 'Not enough money',
        422 => 'This key was already used for a different request',
    ];

    public function deposit(Request $request): JsonResponse
    {
        return $this->once($request, null, 'account');
    }

    public function withdraw(Request $request): JsonResponse
    {
        return $this->once($request, 'account', null);
    }

    public function transfer(Request $request): JsonResponse
    {
        return $this->once($request, 'from', 'to');
    }

    public function state(): JsonResponse
    {
        $accounts = DB::table('accounts')->pluck('balance', 'name')->map(fn ($balance) => (int) $balance);

        return response()->json(['accounts' => (object) $accounts->all()]);
    }

    public function reset(Request $request): JsonResponse
    {
        // Wipes all money, so it does not exist in production.
        abort_if(app()->isProduction(), 404);

        $accounts = json_decode($request->getContent())->accounts ?? null;

        if (! $accounts instanceof stdClass) {
            return $this->answer(400);
        }

        $rows = [];

        foreach ((array) $accounts as $name => $balance) {
            if (! is_int($balance) || $balance < 0) {
                return $this->answer(400);
            }

            $rows[] = ['name' => (string) $name, 'balance' => $balance];
        }

        DB::transaction(function () use ($rows) {
            DB::table('idempotency_keys')->delete();
            DB::table('accounts')->delete();
            DB::table('accounts')->insert($rows);
        }, 5);

        return $this->answer(200);
    }

    /**
     * Runs a money request at most once per key and repeats its first answer.
     */
    private function once(Request $request, ?string $source, ?string $target): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key');

        if ($key === '') {
            return $this->answer(400);
        }

        // Read the raw body: Laravel's input() trims strings, which would turn " ali" into "ali".
        $body = json_decode($request->getContent());
        $keyHash = hash('sha256', $key);
        $fingerprint = $this->fingerprint($request, $body);

        // The key and the money commit together or not at all. Retried on deadlock.
        $status = DB::transaction(function () use ($keyHash, $fingerprint, $body, $source, $target) {
            // A concurrent request with the same key waits here until the first one commits.
            $claimed = DB::table('idempotency_keys')->insertOrIgnore([
                'key_hash' => $keyHash,
                'fingerprint' => $fingerprint,
            ]);

            if (! $claimed) {
                $first = DB::table('idempotency_keys')->where('key_hash', $keyHash)->sharedLock()->first();

                return $first->fingerprint === $fingerprint ? (int) $first->status : 422;
            }

            $status = $this->move($body, $source, $target);

            DB::table('idempotency_keys')->where('key_hash', $keyHash)->update(['status' => $status]);

            return $status;
        }, 5);

        return $this->answer($status);
    }

    private function move(mixed $body, ?string $source, ?string $target): int
    {
        $cents = $body->cents ?? null;

        if (! is_int($cents) || $cents <= 0) {
            return 400;
        }

        $from = $source === null ? null : ($body->{$source} ?? null);
        $to = $target === null ? null : ($body->{$target} ?? null);

        if (($source !== null && ! is_string($from)) || ($target !== null && ! is_string($to))) {
            return 404;
        }

        $names = array_filter([$from, $to], is_string(...));

        // Always lock in the same order, so opposite transfers cannot deadlock.
        sort($names, SORT_STRING);

        $balances = [];

        foreach ($names as $name) {
            $balance = DB::table('accounts')->where('name', $name)->lockForUpdate()->value('balance');

            if ($balance === null) {
                return 404;
            }

            $balances[$name] = (int) $balance;
        }

        if ($from !== null && $balances[$from] < $cents) {
            return 409;
        }

        // An amount that would overflow the balance is refused.
        if ($to !== null && $to !== $from && $balances[$to] > PHP_INT_MAX - $cents) {
            return 400;
        }

        if ($from !== null) {
            DB::table('accounts')->where('name', $from)->decrement('balance', $cents);
        }

        if ($to !== null) {
            DB::table('accounts')->where('name', $to)->increment('balance', $cents);
        }

        return 200;
    }

    /**
     * Identifies a request regardless of field order and whitespace.
     */
    private function fingerprint(Request $request, mixed $body): string
    {
        $canonical = $body === null ? false : json_encode($this->sortFields($body), JSON_PRESERVE_ZERO_FRACTION);

        return hash('sha256', $request->path()."\n".($canonical === false ? $request->getContent() : $canonical));
    }

    private function sortFields(mixed $value): mixed
    {
        if ($value instanceof stdClass) {
            $fields = (array) $value;
            ksort($fields, SORT_STRING);

            return (object) array_map($this->sortFields(...), $fields);
        }

        return is_array($value) ? array_map($this->sortFields(...), $value) : $value;
    }

    private function answer(int $status): JsonResponse
    {
        return response()->json(['message' => self::MESSAGES[$status]], $status);
    }
}
