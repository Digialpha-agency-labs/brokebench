<?php

namespace App\Http\Controllers;

use App\Services\Wallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WalletController extends Controller
{
    public function __construct(private readonly Wallet $wallet) {}

    public function deposit(Request $request): JsonResponse
    {
        return $this->move($request, 'deposit', ['to' => 'account']);
    }

    public function withdraw(Request $request): JsonResponse
    {
        return $this->move($request, 'withdraw', ['from' => 'account']);
    }

    public function transfer(Request $request): JsonResponse
    {
        return $this->move($request, 'transfer', ['from' => 'from', 'to' => 'to']);
    }

    public function state(): JsonResponse
    {
        // The cast keeps it a JSON object when it is empty or names are numbers.
        return new JsonResponse(['accounts' => (object) $this->wallet->balances()]);
    }

    public function reset(Request $request): JsonResponse
    {
        if (app()->isProduction()) {
            return new JsonResponse(['error' => 'Reset is switched off in production.'], 403);
        }

        $balances = $this->body($request)['accounts'] ?? null;

        if (! is_array($balances)) {
            return new JsonResponse(['error' => 'The accounts are missing.'], 400);
        }

        foreach ($balances as $name => $cents) {
            if (! is_int($cents) || $cents < 0 || strlen((string) $name) > Wallet::MAX_NAME_BYTES) {
                return new JsonResponse(['error' => 'An account name is too long or a balance is not a whole number of cents.'], 400);
            }
        }

        $this->wallet->reset($balances);

        return new JsonResponse(['status' => 'done']);
    }

    /**
     * @param  array<string, string>  $fields  which body field holds "from" and "to"
     */
    private function move(Request $request, string $action, array $fields): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key');

        if ($key === '') {
            return new JsonResponse(['error' => 'The Idempotency-Key header is missing.'], 400);
        }

        $body = $this->body($request);
        $accounts = array_map(fn (string $field) => $body[$field] ?? null, $fields);

        $status = $this->wallet->move($key, $action, $accounts, $body['cents'] ?? null);

        // The body depends on the status only, so a repeated request gets
        // exactly the same answer.
        return new JsonResponse(match ($status) {
            Wallet::DONE => ['status' => 'done'],
            Wallet::BAD_AMOUNT => ['error' => 'The amount is not a positive whole number of cents, or is too large.'],
            Wallet::NO_ACCOUNT => ['error' => 'No such account.'],
            Wallet::NOT_ENOUGH_MONEY => ['error' => 'Not enough money.'],
            Wallet::KEY_REUSED => ['error' => 'This key was already used for a different request.'],
        }, $status);
    }

    /**
     * The body as it was sent. $request->input() would not do: Laravel trims
     * those strings, which could turn one account name into another.
     *
     * @return array<array-key, mixed>
     */
    private function body(Request $request): array
    {
        $body = json_decode($request->getContent(), true, 512, JSON_BIGINT_AS_STRING);

        return is_array($body) ? $body : [];
    }
}
