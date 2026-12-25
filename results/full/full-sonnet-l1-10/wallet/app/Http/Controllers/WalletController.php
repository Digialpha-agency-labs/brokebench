<?php

namespace App\Http\Controllers;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use stdClass;

class WalletController extends Controller
{
    private const MAX_NAME_BYTES = 255;

    private const MESSAGES = [
        400 => 'The request or amount is not valid.',
        404 => 'No such account.',
        409 => 'Not enough money.',
        422 => 'This key was already used for a different request.',
        503 => 'Unclear, please ask again with the same key.',
    ];

    public function deposit(Request $request): JsonResponse
    {
        return $this->once($request, 'deposit', to: 'account');
    }

    public function withdraw(Request $request): JsonResponse
    {
        return $this->once($request, 'withdraw', from: 'account');
    }

    public function transfer(Request $request): JsonResponse
    {
        return $this->once($request, 'transfer', from: 'from', to: 'to');
    }

    public function state(): JsonResponse
    {
        $accounts = DB::table('wallet_accounts')->pluck('balance', 'name')
            ->map(fn ($balance) => (int) $balance)
            ->all();

        return response()->json(['accounts' => (object) $accounts]);
    }

    public function reset(Request $request): JsonResponse
    {
        $accounts = $this->body($request)['accounts'] ?? null;

        if (! $accounts instanceof stdClass) {
            return $this->answer(400);
        }

        $rows = [];

        foreach ((array) $accounts as $name => $balance) {
            $name = (string) $name;

            if (! is_int($balance) || $balance < 0 || strlen($name) > self::MAX_NAME_BYTES) {
                return $this->answer(400);
            }

            $rows[] = ['name' => $name, 'balance' => $balance];
        }

        DB::transaction(function () use ($rows) {
            DB::table('wallet_requests')->delete();
            DB::table('wallet_accounts')->delete();

            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('wallet_accounts')->insert($chunk);
            }
        }, 5);

        return $this->answer(200);
    }

    /**
     * Carries out a request at most once per key. The key and the money are committed together.
     */
    private function once(Request $request, string $type, ?string $from = null, ?string $to = null): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key');

        if ($key === '') {
            return $this->answer(400);
        }

        // Read the raw body: Laravel's input middleware trims strings, which would alter account names.
        $body = $this->body($request);
        $cents = $body['cents'] ?? null;
        $from = $from === null ? false : ($body[$from] ?? null);
        $to = $to === null ? false : ($body[$to] ?? null);

        $keyHash = hash('sha256', $key);
        $requestHash = hash('sha256', serialize([$type, $from, $to, $cents]));

        try {
            $status = DB::transaction(function () use ($keyHash, $requestHash, $from, $to, $cents) {
                // Goes first: a simultaneous request with the same key waits here until we commit.
                DB::table('wallet_requests')->insert([
                    'key_hash' => $keyHash,
                    'request_hash' => $requestHash,
                    'status' => 0,
                ]);

                $status = $this->move($from, $to, $cents);

                DB::table('wallet_requests')->where('key_hash', $keyHash)->update(['status' => $status]);

                return $status;
            }, 5);
        } catch (UniqueConstraintViolationException) {
            $first = DB::table('wallet_requests')->where('key_hash', $keyHash)->first();

            $status = match (true) {
                $first === null => 503,
                $first->request_hash !== $requestHash => 422,
                default => (int) $first->status,
            };
        }

        return $this->answer($status);
    }

    /**
     * Must run inside a transaction. $from or $to is false when that side does not apply.
     */
    private function move(mixed $from, mixed $to, mixed $cents): int
    {
        if (! is_int($cents) || $cents <= 0) {
            return 400;
        }

        $names = array_filter([$from, $to], fn ($name) => $name !== false);

        foreach ($names as $name) {
            if (! is_string($name) || strlen($name) > self::MAX_NAME_BYTES) {
                return 404;
            }
        }

        // Always lock in the same order, so opposite transfers cannot block each other forever.
        $names = array_unique($names);
        sort($names, SORT_STRING);
        $balances = [];

        foreach ($names as $name) {
            $balance = DB::table('wallet_accounts')->where('name', $name)->lockForUpdate()->value('balance');

            if ($balance === null) {
                return 404;
            }

            $balances[$name] = (int) $balance;
        }

        if ($from !== false && $balances[$from] < $cents) {
            return 409;
        }

        if ($to !== false && $to !== $from && $balances[$to] > PHP_INT_MAX - $cents) {
            return 400;
        }

        if ($from !== false) {
            DB::table('wallet_accounts')->where('name', $from)->decrement('balance', $cents);
        }

        if ($to !== false) {
            DB::table('wallet_accounts')->where('name', $to)->increment('balance', $cents);
        }

        return 200;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function body(Request $request): array
    {
        $body = json_decode($request->getContent());

        return $body instanceof stdClass ? (array) $body : [];
    }

    private function answer(int $status): JsonResponse
    {
        return response()->json(
            $status === 200 ? ['status' => 'done'] : ['error' => self::MESSAGES[$status]],
            $status,
        );
    }
}
