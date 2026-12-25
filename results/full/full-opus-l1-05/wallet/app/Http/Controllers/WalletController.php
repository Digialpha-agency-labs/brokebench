<?php

namespace App\Http\Controllers;

use App\Services\Wallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WalletController extends Controller
{
    private const MESSAGES = [
        Wallet::DONE => 'Done.',
        Wallet::INVALID_AMOUNT => 'The amount is not a positive whole number of cents, or it is too large.',
        Wallet::NO_SUCH_ACCOUNT => 'No such account.',
        Wallet::NOT_ENOUGH_MONEY => 'Not enough money.',
        Wallet::KEY_REUSED => 'This key was already used for a different request.',
    ];

    public function __construct(private readonly Wallet $wallet) {}

    public function deposit(Request $request): JsonResponse
    {
        return $this->move($request, from: [], to: ['account']);
    }

    public function withdraw(Request $request): JsonResponse
    {
        return $this->move($request, from: ['account'], to: []);
    }

    public function transfer(Request $request): JsonResponse
    {
        return $this->move($request, from: ['from'], to: ['to']);
    }

    public function state(): JsonResponse
    {
        return $this->accounts();
    }

    public function reset(Request $request): JsonResponse
    {
        // This wipes every balance, so it must never work on the live shop.
        if (app()->isProduction()) {
            return $this->message('Reset is not available in production.', 403);
        }

        $accounts = $this->body($request)['accounts'] ?? null;

        if (! is_array($accounts)) {
            return $this->message('The accounts are missing.', 400);
        }

        foreach ($accounts as $name => $balance) {
            if (! is_int($balance) || $balance < 0) {
                return $this->message('A balance is not a whole number of cents, zero or more.', 400);
            }

            if (strlen((string) $name) > Wallet::MAX_NAME_BYTES) {
                return $this->message('An account name is too long.', 400);
            }
        }

        $this->wallet->reset($accounts);

        return $this->accounts();
    }

    /**
     * @param  list<string>  $from  body fields naming the accounts that pay
     * @param  list<string>  $to  body fields naming the accounts that receive
     */
    private function move(Request $request, array $from, array $to): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key');

        if ($key === '') {
            return $this->message('The Idempotency-Key header is missing.', 400);
        }

        $body = $this->body($request);

        // Not remembered under the key: a damaged body may be sent again intact.
        if ($body === null) {
            return $this->message('The body is not a JSON object.', 400);
        }

        $read = fn (string $field) => $body[$field] ?? null;

        $status = $this->wallet->move(
            $key,
            array_map($read, $from),
            array_map($read, $to),
            $read('cents'),
        );

        return $this->message(self::MESSAGES[$status], $status);
    }

    /**
     * The body as it was sent. Laravel's own input is trimmed by middleware,
     * which would turn " ali" into "ali".
     *
     * @return array<array-key, mixed>|null
     */
    private function body(Request $request): ?array
    {
        $body = json_decode($request->getContent(), true, flags: JSON_BIGINT_AS_STRING);

        return is_array($body) ? $body : null;
    }

    private function accounts(): JsonResponse
    {
        // Forced, because no accounts, or accounts named "0", "1", ..., would become a list.
        return response()->json(
            ['accounts' => $this->wallet->balances()],
            options: JSON_FORCE_OBJECT,
        );
    }

    private function message(string $message, int $status): JsonResponse
    {
        return response()->json(['message' => $message], $status);
    }
}
