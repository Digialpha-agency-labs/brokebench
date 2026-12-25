<?php

namespace App\Http\Controllers;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use stdClass;

class WalletController extends Controller
{
    private const MAX_BYTES = 255;

    private const MESSAGES = [
        400 => 'Invalid request',
        403 => 'Not allowed',
        404 => 'No such account',
        409 => 'Not enough money',
        422 => 'This key was already used for a different request',
        503 => 'Please try again',
    ];

    public function deposit(Request $request): JsonResponse
    {
        return $this->once($request, fn (array $body) => $this->move(null, $body['account'] ?? null, $body['cents'] ?? null));
    }

    public function withdraw(Request $request): JsonResponse
    {
        return $this->once($request, fn (array $body) => $this->move($body['account'] ?? null, null, $body['cents'] ?? null));
    }

    public function transfer(Request $request): JsonResponse
    {
        return $this->once($request, function (array $body) {
            // A null side means money entering or leaving, so a transfer must name both.
            if (! isset($body['from'], $body['to'])) {
                return is_int($body['cents'] ?? null) && $body['cents'] > 0 ? 404 : 400;
            }

            return $this->move($body['from'], $body['to'], $body['cents'] ?? null);
        });
    }

    public function state(): JsonResponse
    {
        $accounts = DB::table('wallet_accounts')->orderBy('name')->pluck('balance', 'name')
            ->map(fn ($balance) => (int) $balance)
            ->all();

        return new JsonResponse(['accounts' => (object) $accounts]);
    }

    public function reset(Request $request): JsonResponse
    {
        // Anyone calling this could rewrite every balance, so a live shop refuses it.
        if (app()->isProduction()) {
            return $this->answer(403);
        }

        $body = $this->normalize(json_decode($request->getContent()));

        if (! $body instanceof stdClass || ! ($body->accounts ?? null) instanceof stdClass) {
            return $this->answer(400);
        }

        $rows = [];

        foreach ((array) $body->accounts as $name => $balance) {
            $name = (string) $name;

            if ($name === '' || strlen($name) > self::MAX_BYTES || ! is_int($balance) || $balance < 0) {
                return $this->answer(400);
            }

            $rows[] = ['name' => $name, 'balance' => $balance];
        }

        DB::transaction(function () use ($rows) {
            DB::table('wallet_keys')->delete();
            DB::table('wallet_accounts')->delete();

            foreach (array_chunk($rows, 1000) as $chunk) {
                DB::table('wallet_accounts')->insert($chunk);
            }
        }, 5);

        return $this->answer(200);
    }

    /**
     * Runs the operation at most once per key and repeats its answer afterwards.
     *
     * @param  callable(array<mixed>): int  $operation
     */
    private function once(Request $request, callable $operation): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key');

        if ($key === '' || strlen($key) > self::MAX_BYTES) {
            return $this->answer(400);
        }

        $body = $this->normalize(json_decode($request->getContent()));
        $hash = hash('sha256', serialize([$request->path(), $body ?? $request->getContent()]));

        try {
            // The key and the money are committed together, or not at all.
            $status = DB::transaction(function () use ($key, $hash, $body, $operation) {
                // A simultaneous request with the same key waits here until we commit.
                DB::table('wallet_keys')->insert(['key' => $key, 'request_hash' => $hash, 'status' => 0]);

                $status = $body instanceof stdClass ? $operation((array) $body) : 400;

                DB::table('wallet_keys')->where('key', $key)->update(['status' => $status]);

                return $status;
            }, 5);
        } catch (UniqueConstraintViolationException) {
            $used = DB::table('wallet_keys')->where('key', $key)->first();

            if ($used === null) {
                return $this->answer(503);
            }

            $status = $used->request_hash === $hash ? (int) $used->status : 422;
        }

        return $this->answer($status);
    }

    /** Must run inside a transaction. A null side is the world outside the wallet. */
    private function move(mixed $from, mixed $to, mixed $cents): int
    {
        if (! is_int($cents) || $cents <= 0) {
            return 400;
        }

        $names = array_values(array_filter([$from, $to], fn ($name) => $name !== null));

        if ($names === [] || array_filter($names, is_string(...)) !== $names) {
            return 404;
        }

        // Locking in name order keeps opposite transfers from deadlocking.
        $balances = DB::table('wallet_accounts')
            ->whereIn('name', $names)
            ->orderBy('name')
            ->lockForUpdate()
            ->pluck('balance', 'name');

        foreach ($names as $name) {
            if (! $balances->has($name)) {
                return 404;
            }
        }

        if ($from !== null && (int) $balances[$from] < $cents) {
            return 409;
        }

        if ($from === $to) {
            return 200;
        }

        if ($to !== null && $cents > PHP_INT_MAX - (int) $balances[$to]) {
            return 400;
        }

        if ($from !== null) {
            DB::table('wallet_accounts')->where('name', $from)->decrement('balance', $cents);
        }

        if ($to !== null) {
            DB::table('wallet_accounts')->where('name', $to)->increment('balance', $cents);
        }

        return 200;
    }

    /** Makes field order and the spelling of whole numbers (500 or 500.0) irrelevant. */
    private function normalize(mixed $value): mixed
    {
        if ($value instanceof stdClass) {
            $fields = (array) $value;
            ksort($fields, SORT_STRING);

            return (object) array_map($this->normalize(...), $fields);
        }

        if (is_array($value)) {
            return array_map($this->normalize(...), $value);
        }

        if (is_float($value) && floor($value) === $value && abs($value) <= 2 ** 53) {
            return (int) $value;
        }

        return $value;
    }

    private function answer(int $status): JsonResponse
    {
        return new JsonResponse(
            $status === 200 ? ['status' => 'ok'] : ['error' => self::MESSAGES[$status]],
            $status,
        );
    }
}
