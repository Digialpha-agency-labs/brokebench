<?php

namespace App\Http\Controllers;

use App\Wallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use stdClass;

/**
 * The HTTP side of the wallet, as described in WALLET-API.md.
 *
 * Bodies are decoded here instead of read through $request->input(), because
 * Laravel trims strings there and " ali" is not the same account as "ali".
 */
class WalletController extends Controller
{
    public function __construct(private Wallet $wallet) {}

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
        // An object, so that no accounts gives {} and not [].
        return response()->json(['accounts' => (object) $this->wallet->balances()]);
    }

    public function reset(Request $request): JsonResponse
    {
        // For tests only: this wipes everybody's money.
        abort_if(app()->environment('production'), 404);

        $accounts = $this->body($request)->accounts ?? null;

        if (! $accounts instanceof stdClass) {
            return response()->json(['error' => 'The accounts are missing.'], 400);
        }

        $balances = (array) $accounts;

        foreach ($balances as $name => $balance) {
            if (! is_int($balance) || $balance < 0 || strlen((string) $name) > Wallet::MAX_NAME_LENGTH) {
                return response()->json(['error' => 'An account name or balance is not valid.'], 400);
            }
        }

        $this->wallet->reset($balances);

        return $this->answer(Wallet::DONE);
    }

    /**
     * @param  array<string, string>  $fields  Which body field holds the "from" and "to" account
     */
    private function move(Request $request, string $operation, array $fields): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key');

        if ($key === '') {
            return response()->json(['error' => 'The Idempotency-Key header is missing.'], 400);
        }

        $body = $this->body($request);
        $accounts = array_map(fn (string $field) => $body->{$field} ?? null, $fields);

        return $this->answer($this->wallet->move($key, $operation, $accounts, $body->cents ?? null));
    }

    private function body(Request $request): stdClass
    {
        $body = json_decode($request->getContent());

        return $body instanceof stdClass ? $body : new stdClass;
    }

    /**
     * The answer depends on the status alone, so a repeated request gets
     * exactly the same answer as the first time.
     */
    private function answer(int $status): JsonResponse
    {
        return response()->json(match ($status) {
            Wallet::DONE => ['status' => 'done'],
            Wallet::INVALID => ['error' => 'The amount is not a positive whole number of cents, or is too large.'],
            Wallet::NO_ACCOUNT => ['error' => 'No such account.'],
            Wallet::NOT_ENOUGH_MONEY => ['error' => 'Not enough money.'],
            Wallet::KEY_REUSED => ['error' => 'This key was already used for a different request.'],
        }, $status);
    }
}
