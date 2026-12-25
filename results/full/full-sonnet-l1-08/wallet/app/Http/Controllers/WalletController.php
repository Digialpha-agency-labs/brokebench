<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use stdClass;

class WalletController extends Controller
{
    private const ERRORS = [
        400 => 'The amount is not a positive whole number',
        404 => 'No such account',
        409 => 'Not enough money',
        422 => 'This key was already used for a different request',
    ];

    public function deposit(Request $request): JsonResponse
    {
        return $this->once($request, 'deposit', fn (stdClass $body, int $cents) => $this->move(null, $body->account ?? null, $cents));
    }

    public function withdraw(Request $request): JsonResponse
    {
        return $this->once($request, 'withdraw', fn (stdClass $body, int $cents) => $this->move($body->account ?? null, null, $cents));
    }

    public function transfer(Request $request): JsonResponse
    {
        return $this->once($request, 'transfer', function (stdClass $body, int $cents) {
            $from = $body->from ?? null;
            $to = $body->to ?? null;

            return is_string($from) && is_string($to) ? $this->move($from, $to, $cents) : 404;
        });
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
        // Anyone who can reach this can rewrite every balance.
        abort_if(app()->isProduction(), 403, 'Reset is for tests only');

        $accounts = json_decode($request->getContent())->accounts ?? null;

        abort_unless($accounts instanceof stdClass, 400, 'Expected {"accounts":{...}}');

        $rows = [];

        foreach ((array) $accounts as $name => $balance) {
            $name = (string) $name;

            abort_unless(is_int($balance) && $balance >= 0 && strlen($name) <= 255, 400, 'Invalid account');

            $rows[] = ['name' => $name, 'balance' => $balance];
        }

        DB::transaction(function () use ($rows) {
            DB::table('wallet_requests')->delete();
            DB::table('wallet_accounts')->delete();

            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('wallet_accounts')->insert($chunk);
            }
        }, 5);

        return response()->json(['ok' => true]);
    }

    /**
     * Run a money request at most once per key, and repeat its first answer afterwards.
     *
     * @param  callable(stdClass, int): int  $operation
     */
    private function once(Request $request, string $name, callable $operation): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key');

        if ($key === '') {
            return response()->json(['error' => 'The Idempotency-Key header is required'], 400);
        }

        $raw = $request->getContent();
        $body = json_decode($raw);
        $canonical = json_last_error() === JSON_ERROR_NONE
            ? json_encode($this->sortKeys($body), JSON_PRESERVE_ZERO_FRACTION)
            : false;

        $keyHash = hash('sha256', $key);
        $requestHash = hash('sha256', $name."\n".($canonical === false ? $raw : $canonical));

        // The key and the money commit together or not at all.
        $status = DB::transaction(function () use ($keyHash, $requestHash, $body, $operation) {
            // A concurrent request with the same key waits here until this one has finished.
            $isNew = DB::table('wallet_requests')->insertOrIgnore([
                'key_hash' => $keyHash,
                'request_hash' => $requestHash,
                'status' => 0,
            ]);

            if (! $isNew) {
                $first = DB::table('wallet_requests')->where('key_hash', $keyHash)->sharedLock()->first();

                return $first->request_hash === $requestHash ? (int) $first->status : 422;
            }

            $cents = $body instanceof stdClass ? ($body->cents ?? null) : null;
            $status = is_int($cents) && $cents > 0 ? $operation($body, $cents) : 400;

            DB::table('wallet_requests')->where('key_hash', $keyHash)->update(['status' => $status]);

            return $status;
        }, 5);

        return response()->json(
            $status === 200 ? ['ok' => true] : ['error' => self::ERRORS[$status]],
            $status,
        );
    }

    /**
     * Must run inside a transaction. A null side is money entering or leaving the shop.
     */
    private function move(mixed $from, mixed $to, int $cents): int
    {
        $names = array_values(array_filter([$from, $to], is_string(...)));

        if ($names === []) {
            return 404;
        }

        // Always locked in name order, so that opposite transfers do not deadlock.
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

    private function sortKeys(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map($this->sortKeys(...), $value);
        }

        if (! $value instanceof stdClass) {
            return $value;
        }

        $properties = (array) $value;
        ksort($properties, SORT_STRING);

        return (object) array_map($this->sortKeys(...), $properties);
    }
}
