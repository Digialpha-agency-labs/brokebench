<?php

namespace App\Http\Controllers;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use stdClass;

class WalletController extends Controller
{
    private const ATTEMPTS = 5;

    public function deposit(Request $request): JsonResponse
    {
        return $this->once($request, fromField: null, toField: 'account');
    }

    public function withdraw(Request $request): JsonResponse
    {
        return $this->once($request, fromField: 'account', toField: null);
    }

    public function transfer(Request $request): JsonResponse
    {
        return $this->once($request, fromField: 'from', toField: 'to');
    }

    public function state(): JsonResponse
    {
        $balances = DB::table('accounts')->orderBy('name')->pluck('balance', 'name')
            ->map(fn ($balance) => (int) $balance);

        return new JsonResponse(['accounts' => (object) $balances->all()]);
    }

    public function reset(Request $request): JsonResponse
    {
        // This wipes all money, so it must never work on the live shop.
        if (app()->isProduction()) {
            return new JsonResponse(['error' => 'Reset is disabled in production.'], 403);
        }

        $accounts = $this->body($request)?->accounts ?? null;

        if (! $accounts instanceof stdClass) {
            return $this->answer(400);
        }

        $rows = [];

        foreach ((array) $accounts as $name => $balance) {
            $name = (string) $name;

            if ($name === '' || strlen($name) > 255 || ! is_int($balance) || $balance < 0) {
                return $this->answer(400);
            }

            $rows[] = ['name' => $name, 'balance' => $balance];
        }

        DB::transaction(function () use ($rows) {
            DB::table('idempotency_keys')->delete();
            DB::table('accounts')->delete();

            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('accounts')->insert($chunk);
            }
        }, self::ATTEMPTS);

        return $this->answer(200);
    }

    /**
     * Carry out the request only if its key is new, otherwise repeat the first answer.
     */
    private function once(Request $request, ?string $fromField, ?string $toField): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key');
        $body = $this->body($request);

        if ($key === '' || $body === null) {
            return new JsonResponse(['error' => 'An Idempotency-Key header and a JSON object body are required.'], 400);
        }

        $keyHash = hash('sha256', $key);
        $requestHash = hash('sha256', serialize([$request->path(), $this->canonical($body)]));

        try {
            $status = DB::transaction(function () use ($keyHash, $requestHash, $body, $fromField, $toField) {
                // Claiming the key first makes a simultaneous duplicate wait here until we commit.
                DB::table('idempotency_keys')->insert([
                    'key_hash' => $keyHash,
                    'request_hash' => $requestHash,
                    'status' => 0,
                ]);

                $status = $this->move($body, $fromField, $toField);

                DB::table('idempotency_keys')->where('key_hash', $keyHash)->update(['status' => $status]);

                return $status;
            }, self::ATTEMPTS);
        } catch (UniqueConstraintViolationException $e) {
            $first = DB::table('idempotency_keys')->where('key_hash', $keyHash)->first();

            if ($first === null) {
                throw $e;
            }

            $status = $first->request_hash === $requestHash ? (int) $first->status : 422;
        }

        return $this->answer($status);
    }

    /**
     * Must run inside a transaction. Returns the HTTP status of the outcome.
     */
    private function move(stdClass $body, ?string $fromField, ?string $toField): int
    {
        $cents = $body->cents ?? null;

        if (! is_int($cents) || $cents < 1) {
            return 400;
        }

        $from = $fromField === null ? null : ($body->{$fromField} ?? null);
        $to = $toField === null ? null : ($body->{$toField} ?? null);

        if (($fromField !== null && ! is_string($from)) || ($toField !== null && ! is_string($to))) {
            return 404;
        }

        $names = array_values(array_filter([$from, $to], is_string(...)));

        // Always locked in name order, so opposite transfers do not deadlock.
        $balances = DB::table('accounts')->whereIn('name', $names)->orderBy('name')
            ->lockForUpdate()->pluck('balance', 'name');

        foreach ($names as $name) {
            if (! $balances->has($name)) {
                return 404;
            }
        }

        if ($from !== null && (int) $balances[$from] < $cents) {
            return 409;
        }

        // A balance too large to store is refused.
        if ($to !== null && $to !== $from && (int) $balances[$to] > PHP_INT_MAX - $cents) {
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
     * Read the raw body, because Laravel's input trimming would alter account names.
     */
    private function body(Request $request): ?stdClass
    {
        $body = json_decode($request->getContent());

        return $body instanceof stdClass ? $body : null;
    }

    /**
     * Sort object fields, so that their order does not make a request "different".
     */
    private function canonical(mixed $value): mixed
    {
        if ($value instanceof stdClass) {
            $fields = (array) $value;
            ksort($fields, SORT_STRING);

            return (object) array_map($this->canonical(...), $fields);
        }

        return is_array($value) ? array_map($this->canonical(...), $value) : $value;
    }

    private function answer(int $status): JsonResponse
    {
        return new JsonResponse(match ($status) {
            200 => ['status' => 'ok'],
            400 => ['error' => 'The amount or request is not valid.'],
            404 => ['error' => 'No such account.'],
            409 => ['error' => 'Not enough money.'],
            422 => ['error' => 'This key was already used for a different request.'],
        }, $status);
    }
}
