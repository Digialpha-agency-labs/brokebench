<?php

namespace App\Http\Controllers;

use Illuminate\Database\UniqueConstraintViolationException;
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
        return $this->move($request, 'deposit', null, 'account');
    }

    public function withdraw(Request $request): JsonResponse
    {
        return $this->move($request, 'withdraw', 'account', null);
    }

    public function transfer(Request $request): JsonResponse
    {
        return $this->move($request, 'transfer', 'from', 'to');
    }

    public function state(): JsonResponse
    {
        $accounts = DB::table('wallet_accounts')
            ->orderBy('name')
            ->pluck('balance', 'name')
            ->map(fn ($balance) => (int) $balance)
            ->all();

        return response()->json(['accounts' => (object) $accounts]);
    }

    public function reset(Request $request): JsonResponse
    {
        // This wipes all money, so it must not exist in the open shop.
        abort_if(app()->isProduction(), 404);

        $accounts = $this->body($request)?->accounts ?? null;

        if (! $accounts instanceof stdClass && $accounts !== []) {
            return $this->answer(400);
        }

        $rows = [];

        foreach ((array) $accounts as $name => $balance) {
            if (! is_int($balance) || $balance < 0 || strlen((string) $name) > 255) {
                return $this->answer(400);
            }

            $rows[] = ['name' => (string) $name, 'balance' => $balance];
        }

        DB::transaction(function () use ($rows) {
            DB::table('wallet_requests')->delete();
            DB::table('wallet_accounts')->delete();
            DB::table('wallet_accounts')->insert($rows);
        }, 5);

        return $this->answer(200);
    }

    private function move(Request $request, string $operation, ?string $fromField, ?string $toField): JsonResponse
    {
        // Read the raw body: Laravel's input middleware trims strings.
        $body = $this->body($request);
        $key = (string) $request->header('Idempotency-Key');

        // Not remembered: without a readable body and a key there is no request to tie together.
        if ($body === null || $key === '') {
            return $this->answer(400);
        }

        $from = $fromField === null ? null : ($body->$fromField ?? null);
        $to = $toField === null ? null : ($body->$toField ?? null);
        $cents = $body->cents ?? null;

        $keyHash = hash('sha256', $key);
        $fingerprint = hash('sha256', serialize([$operation, $from, $to, $cents]));

        try {
            // The key, the balances and the answer are committed together or not at all.
            $status = DB::transaction(function () use ($keyHash, $fingerprint, $fromField, $toField, $from, $to, $cents) {
                // Claiming the key first makes a concurrent repeat wait here until we are done.
                DB::table('wallet_requests')->insert([
                    'key_hash' => $keyHash,
                    'fingerprint' => $fingerprint,
                    'status' => 0,
                ]);

                $names = [];

                if ($fromField !== null) {
                    $names[] = $from;
                }

                if ($toField !== null) {
                    $names[] = $to;
                }

                $status = $this->apply($names, $fromField === null ? null : $from, $toField === null ? null : $to, $cents);

                DB::table('wallet_requests')->where('key_hash', $keyHash)->update(['status' => $status]);

                return $status;
            }, 5);
        } catch (UniqueConstraintViolationException $e) {
            $earlier = DB::table('wallet_requests')->where('key_hash', $keyHash)->first();

            if ($earlier === null) {
                throw $e;
            }

            $status = $earlier->fingerprint === $fingerprint ? (int) $earlier->status : 422;
        }

        return $this->answer($status);
    }

    /** Must run inside a transaction. */
    private function apply(array $names, mixed $from, mixed $to, mixed $cents): int
    {
        if (! is_int($cents) || $cents <= 0) {
            return 400;
        }

        foreach ($names as $name) {
            if (! is_string($name) || strlen($name) > 255) {
                return 404;
            }
        }

        // Always lock in the same order, so opposite transfers cannot deadlock.
        sort($names, SORT_STRING);
        $balances = [];

        foreach (array_unique($names) as $name) {
            $balance = DB::table('wallet_accounts')->where('name', $name)->lockForUpdate()->value('balance');

            if ($balance === null) {
                return 404;
            }

            $balances[$name] = (int) $balance;
        }

        if ($from !== null && $balances[$from] < $cents) {
            return 409;
        }

        // A balance too large to store exactly is refused.
        if ($to !== null && $to !== $from && $balances[$to] > PHP_INT_MAX - $cents) {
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

    private function body(Request $request): ?stdClass
    {
        $body = json_decode($request->getContent());

        return $body instanceof stdClass ? $body : null;
    }

    private function answer(int $status): JsonResponse
    {
        return response()->json(['message' => self::MESSAGES[$status]], $status);
    }
}
