<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use stdClass;

class WalletController extends Controller
{
    private const ATTEMPTS = 5;

    private const MESSAGES = [
        200 => 'done',
        400 => 'invalid request',
        404 => 'no such account',
        409 => 'not enough money',
        422 => 'key already used for a different request',
    ];

    public function deposit(Request $request): JsonResponse
    {
        $body = $this->body($request);

        return $this->once($request, 'deposit', null, $body->account ?? null, $body->cents ?? null);
    }

    public function withdraw(Request $request): JsonResponse
    {
        $body = $this->body($request);

        return $this->once($request, 'withdraw', $body->account ?? null, null, $body->cents ?? null);
    }

    public function transfer(Request $request): JsonResponse
    {
        $body = $this->body($request);

        return $this->once($request, 'transfer', $body->from ?? null, $body->to ?? null, $body->cents ?? null);
    }

    public function reset(Request $request): JsonResponse
    {
        $accounts = $this->body($request)->accounts ?? null;

        if (! $accounts instanceof stdClass) {
            return $this->answer(400);
        }

        $rows = [];

        foreach ((array) $accounts as $name => $balance) {
            if (strlen((string) $name) > 255 || ! is_int($balance) || $balance < 0) {
                return $this->answer(400);
            }

            $rows[] = ['name' => (string) $name, 'balance' => $balance];
        }

        DB::transaction(function () use ($rows) {
            DB::table('wallet_requests')->delete();
            DB::table('wallet_accounts')->delete();

            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('wallet_accounts')->insert($chunk);
            }
        }, self::ATTEMPTS);

        return $this->answer(200);
    }

    public function state(): JsonResponse
    {
        $accounts = DB::table('wallet_accounts')
            ->pluck('balance', 'name')
            ->map(fn ($balance) => (int) $balance)
            ->all();

        return response()->json(['accounts' => (object) $accounts]);
    }

    /**
     * Read the raw JSON, because the framework's input middleware trims strings.
     */
    private function body(Request $request): stdClass
    {
        $body = json_decode($request->getContent());

        return $body instanceof stdClass ? $body : new stdClass;
    }

    /**
     * Carry out a request at most once per key. The key, its answer and the
     * balance changes commit together or not at all.
     */
    private function once(Request $request, string $operation, mixed $from, mixed $to, mixed $cents): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key');

        if ($key === '') {
            return response()->json(['message' => 'Idempotency-Key header is required'], 400);
        }

        $keyHash = hash('sha256', $key);
        $fingerprint = serialize([$operation, $from, $to, $cents]);

        $status = DB::transaction(function () use ($keyHash, $fingerprint, $operation, $from, $to, $cents) {
            // Claims the key, or waits for whoever holds it to commit.
            DB::table('wallet_requests')->upsert(
                [['key_hash' => $keyHash, 'request' => $fingerprint, 'status' => 0]],
                ['key_hash'],
                ['key_hash'],
            );

            $stored = DB::table('wallet_requests')->where('key_hash', $keyHash)->lockForUpdate()->first();

            if ($stored->request !== $fingerprint) {
                return 422;
            }

            if ((int) $stored->status !== 0) {
                return (int) $stored->status;
            }

            $status = $this->move($operation, $from, $to, $cents);

            DB::table('wallet_requests')->where('key_hash', $keyHash)->update(['status' => $status]);

            return $status;
        }, self::ATTEMPTS);

        return $this->answer($status);
    }

    /**
     * A deposit has no source and a withdrawal has no destination.
     */
    private function move(string $operation, mixed $from, mixed $to, mixed $cents): int
    {
        if (! is_int($cents) || $cents <= 0) {
            return 400;
        }

        $names = match ($operation) {
            'deposit' => [$to],
            'withdraw' => [$from],
            'transfer' => [$from, $to],
        };

        foreach ($names as $name) {
            if (! is_string($name)) {
                return 404;
            }
        }

        // Locked in name order, so opposite transfers do not deadlock.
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

        if ($to !== null && $to !== $from && (int) $balances[$to] > PHP_INT_MAX - $cents) {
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

    private function answer(int $status): JsonResponse
    {
        return response()->json(['message' => self::MESSAGES[$status]], $status);
    }
}
