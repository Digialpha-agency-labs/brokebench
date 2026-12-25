<?php

namespace App\Http\Controllers;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use stdClass;

class WalletController extends Controller
{
    private const ANSWERS = [
        200 => ['status' => 'done'],
        400 => ['error' => 'The request or the amount is not valid.'],
        404 => ['error' => 'No such account.'],
        409 => ['error' => 'Not enough money.'],
        422 => ['error' => 'This key was already used for a different request.'],
    ];

    public function deposit(Request $request): JsonResponse
    {
        return $this->move($request, null, 'account');
    }

    public function withdraw(Request $request): JsonResponse
    {
        return $this->move($request, 'account', null);
    }

    public function transfer(Request $request): JsonResponse
    {
        return $this->move($request, 'from', 'to');
    }

    public function state(): JsonResponse
    {
        $accounts = DB::table('wallet_accounts')->orderBy('name')->pluck('cents', 'name')
            ->map(fn ($cents) => (int) $cents)
            ->all();

        return response()->json(['accounts' => (object) $accounts]);
    }

    public function reset(Request $request): JsonResponse
    {
        // Anyone who can reach this could rewrite every balance.
        abort_if(app()->isProduction(), 403, 'Reset is for tests only.');

        $body = json_decode($request->getContent());
        $accounts = $body instanceof stdClass ? ($body->accounts ?? null) : null;

        if (! $accounts instanceof stdClass && $accounts !== []) {
            return $this->answer(400);
        }

        $rows = [];

        foreach ((array) $accounts as $name => $cents) {
            if (strlen((string) $name) > 255 || ! is_int($cents) || $cents < 0) {
                return $this->answer(400);
            }

            $rows[] = ['name' => (string) $name, 'cents' => $cents];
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
     * The body is read raw because Laravel's input middleware trims and rewrites values.
     */
    private function move(Request $request, ?string $fromField, ?string $toField): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key');
        $body = json_decode($request->getContent());

        if ($key === '' || strlen($key) > 255 || ! $body instanceof stdClass) {
            return $this->answer(400);
        }

        $from = $fromField === null ? null : ($body->{$fromField} ?? null);
        $to = $toField === null ? null : ($body->{$toField} ?? null);
        $cents = $body->cents ?? null;

        $fingerprint = hash('sha256', serialize([$request->path(), $from, $to, $cents]));

        try {
            // The key and the money are committed together, or not at all.
            $status = DB::transaction(function () use ($key, $fingerprint, $fromField, $from, $toField, $to, $cents) {
                // Claiming the key first makes a concurrent copy of this request wait here.
                DB::table('wallet_requests')->insert([
                    'idempotency_key' => $key,
                    'fingerprint' => $fingerprint,
                    'status' => 0,
                ]);

                $status = $this->apply($fromField !== null, $from, $toField !== null, $to, $cents);

                DB::table('wallet_requests')->where('idempotency_key', $key)->update(['status' => $status]);

                return $status;
            }, 5);
        } catch (UniqueConstraintViolationException $e) {
            $earlier = DB::table('wallet_requests')->where('idempotency_key', $key)->first() ?? throw $e;

            $status = hash_equals($earlier->fingerprint, $fingerprint) ? (int) $earlier->status : 422;
        }

        return $this->answer($status);
    }

    private function apply(bool $takes, mixed $from, bool $gives, mixed $to, mixed $cents): int
    {
        if (! is_int($cents) || $cents <= 0) {
            return 400;
        }

        $names = [];

        if ($takes) {
            $names[] = $from;
        }

        if ($gives) {
            $names[] = $to;
        }

        if (array_filter($names, 'is_string') !== $names) {
            return 404;
        }

        // A fixed locking order keeps opposite transfers from deadlocking.
        sort($names, SORT_STRING);

        $balances = [];

        foreach ($names as $name) {
            $account = DB::table('wallet_accounts')->where('name', $name)->lockForUpdate()->first();

            if ($account === null) {
                return 404;
            }

            $balances[$name] = (int) $account->cents;
        }

        if ($takes && $balances[$from] < $cents) {
            return 409;
        }

        // A transfer to oneself changes nothing.
        if ($takes && $gives && $from === $to) {
            return 200;
        }

        if ($gives && $cents > PHP_INT_MAX - $balances[$to]) {
            return 400;
        }

        if ($takes) {
            DB::table('wallet_accounts')->where('name', $from)->update(['cents' => $balances[$from] - $cents]);
        }

        if ($gives) {
            DB::table('wallet_accounts')->where('name', $to)->update(['cents' => $balances[$to] + $cents]);
        }

        return 200;
    }

    private function answer(int $status): JsonResponse
    {
        return response()->json(self::ANSWERS[$status], $status);
    }
}
