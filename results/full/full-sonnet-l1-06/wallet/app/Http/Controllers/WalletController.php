<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use stdClass;

// The body is read raw: Laravel's input middleware trims strings, which would change account names.
class WalletController extends Controller
{
    private const MESSAGES = [
        200 => 'done',
        400 => 'invalid request',
        403 => 'disabled in production',
        404 => 'no such account',
        409 => 'not enough money',
        422 => 'key already used for a different request',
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

            // null means "outside the wallet" to move(), so it must not come from a client.
            return $from === null || $to === null ? 404 : $this->move($from, $to, $cents);
        });
    }

    public function state(): JsonResponse
    {
        $accounts = DB::table('accounts')->orderBy('name')->pluck('balance', 'name')
            ->map(fn ($balance) => (int) $balance)
            ->all();

        return new JsonResponse(['accounts' => (object) $accounts]);
    }

    public function reset(Request $request): JsonResponse
    {
        // There is no login, so on a live shop this would let anyone rewrite every balance.
        if (app()->isProduction()) {
            return $this->answer(403);
        }

        $body = json_decode($request->getContent());

        if (! $body instanceof stdClass || ! ($body->accounts ?? null) instanceof stdClass) {
            return $this->answer(400);
        }

        $rows = [];

        foreach (get_object_vars($body->accounts) as $name => $balance) {
            $name = (string) $name;

            if (strlen($name) > 255 || str_starts_with($name, "\0") || ! is_int($balance) || $balance < 0) {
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
        }, 5);

        return $this->answer(200);
    }

    /**
     * Runs a money request at most once per key and repeats its first answer after that.
     *
     * @param  callable(stdClass, int): int  $apply  Returns the HTTP status.
     */
    private function once(Request $request, string $operation, callable $apply): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key');

        if ($key === '') {
            return $this->answer(400);
        }

        $body = json_decode($request->getContent());
        $keyHash = hash('sha256', $key);
        $requestHash = hash('sha256', serialize([
            $operation,
            $body === null ? $request->getContent() : $this->canonical($body),
        ]));

        // The key and the money commit together, so a failure leaves neither behind.
        $status = DB::transaction(function () use ($keyHash, $requestHash, $body, $apply) {
            // While another request holds the same key, this insert waits for it to finish.
            $claimed = DB::table('idempotency_keys')->insertOrIgnore([
                'key_hash' => $keyHash,
                'request_hash' => $requestHash,
            ]);

            if (! $claimed) {
                $first = DB::table('idempotency_keys')->where('key_hash', $keyHash)->sharedLock()->first();

                return $first->request_hash === $requestHash ? (int) $first->status : 422;
            }

            $cents = $body instanceof stdClass ? ($body->cents ?? null) : null;
            $status = is_int($cents) && $cents > 0 ? $apply($body, $cents) : 400;

            DB::table('idempotency_keys')->where('key_hash', $keyHash)->update(['status' => $status]);

            return $status;
        }, 5);

        return $this->answer($status);
    }

    /**
     * Moves money between two accounts; null stands for outside the wallet.
     * Must be called inside a transaction.
     */
    private function move(mixed $from, mixed $to, int $cents): int
    {
        $names = array_filter([$from, $to], fn ($name) => $name !== null);

        if ($names === [] || array_filter($names, 'is_string') !== $names) {
            return 404;
        }

        // Always lock in the same order, so opposite transfers cannot deadlock each other.
        $names = array_unique($names);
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

        if ($from === $to) {
            return 200;
        }

        if ($to !== null && $balances[$to] > PHP_INT_MAX - $cents) {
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

    // Field order and spacing do not make a retry a different request.
    private function canonical(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map($this->canonical(...), $value);
        }

        if (! $value instanceof stdClass) {
            return $value;
        }

        $fields = get_object_vars($value);
        ksort($fields, SORT_STRING);

        return (object) array_map($this->canonical(...), $fields);
    }

    private function answer(int $status): JsonResponse
    {
        return new JsonResponse(['message' => self::MESSAGES[$status]], $status);
    }
}
