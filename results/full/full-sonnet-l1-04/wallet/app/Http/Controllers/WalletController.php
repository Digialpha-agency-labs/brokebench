<?php

namespace App\Http\Controllers;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Bodies are read raw, because Laravel's input middleware trims strings.
 */
class WalletController extends Controller
{
    private const ATTEMPTS = 5;

    private const MESSAGES = [
        400 => 'The request is not valid.',
        404 => 'No such account.',
        409 => 'Not enough money.',
        422 => 'This key was already used for a different request.',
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
        $accounts = DB::table('wallet_accounts')->orderBy('name')->pluck('balance', 'name')
            ->map(fn ($balance) => (int) $balance)
            ->all();

        return response()->json(['accounts' => (object) $accounts]);
    }

    public function reset(Request $request): JsonResponse
    {
        abort_if(app()->isProduction(), 403, 'Reset is for tests only.');

        $accounts = json_decode($request->getContent())?->accounts ?? null;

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
            DB::table('wallet_requests')->delete();
            DB::table('wallet_accounts')->delete();
            DB::table('wallet_accounts')->insert($rows);
        }, self::ATTEMPTS);

        return $this->answer(200);
    }

    private function move(Request $request, string $operation, ?string $fromField, ?string $toField): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key');

        // Without a key nothing can be done exactly once.
        if ($key === '') {
            return response()->json(['error' => 'The Idempotency-Key header is required.'], 400);
        }

        $keyHash = hash('sha256', $key);
        $fingerprint = $this->fingerprint($operation, $request->getContent());
        $body = json_decode($request->getContent());

        try {
            $status = DB::transaction(function () use ($keyHash, $fingerprint, $body, $operation, $fromField, $toField) {
                // Claiming the key first makes a concurrent repeat wait here until we commit.
                DB::table('wallet_requests')->insert([
                    'key_hash' => $keyHash,
                    'fingerprint' => $fingerprint,
                    'status' => 0,
                ]);

                $cents = $body->cents ?? null;
                $from = $fromField === null ? null : ($body->{$fromField} ?? null);
                $to = $toField === null ? null : ($body->{$toField} ?? null);

                $status = $this->apply($cents, $from, $to, $fromField !== null, $toField !== null);

                DB::table('wallet_requests')->where('key_hash', $keyHash)->update([
                    'status' => $status,
                    ...($status === 200 ? [
                        'operation' => $operation,
                        'from_account' => $from,
                        'to_account' => $to,
                        'cents' => $cents,
                    ] : []),
                ]);

                return $status;
            }, self::ATTEMPTS);
        } catch (UniqueConstraintViolationException $e) {
            $first = DB::table('wallet_requests')->where('key_hash', $keyHash)->first() ?? throw $e;

            $status = hash_equals($first->fingerprint, $fingerprint) ? (int) $first->status : 422;
        }

        return $this->answer($status);
    }

    /**
     * Must run inside a transaction. Changes nothing unless it returns 200.
     */
    private function apply(mixed $cents, mixed $from, mixed $to, bool $takes, bool $gives): int
    {
        if (! is_int($cents) || $cents <= 0) {
            return 400;
        }

        if (($takes && ! is_string($from)) || ($gives && ! is_string($to))) {
            return 404;
        }

        $names = array_unique(array_filter([$from, $to], is_string(...)));
        // Always lock in the same order, so opposite transfers cannot deadlock.
        sort($names, SORT_STRING);

        $balances = [];

        foreach ($names as $name) {
            $balance = DB::table('wallet_accounts')->where('name', $name)->lockForUpdate()->value('balance');

            if ($balance === null) {
                return 404;
            }

            $balances[$name] = (int) $balance;
        }

        if ($takes && $balances[$from] < $cents) {
            return 409;
        }

        if ($gives && $from !== $to && $cents > PHP_INT_MAX - $balances[$to]) {
            return 400;
        }

        if ($from === $to) {
            return 200;
        }

        if ($takes) {
            DB::table('wallet_accounts')->where('name', $from)->decrement('balance', $cents);
        }

        if ($gives) {
            DB::table('wallet_accounts')->where('name', $to)->increment('balance', $cents);
        }

        return 200;
    }

    /**
     * Spacing and field order do not make a request different.
     */
    private function fingerprint(string $operation, string $content): string
    {
        $decoded = json_decode($content);
        $canonical = $decoded === null
            ? false
            : json_encode($this->sortFields($decoded), JSON_PRESERVE_ZERO_FRACTION);

        return hash('sha256', $operation."\n".($canonical === false ? 'raw:'.$content : 'json:'.$canonical));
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
        return response()->json(
            $status === 200 ? ['ok' => true] : ['error' => self::MESSAGES[$status]],
            $status,
        );
    }
}
