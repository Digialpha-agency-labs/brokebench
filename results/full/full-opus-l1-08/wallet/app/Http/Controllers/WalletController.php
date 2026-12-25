<?php

namespace App\Http\Controllers;

use App\Services\Wallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use stdClass;

/**
 * The HTTP side of WALLET-API.md.
 *
 * Bodies are decoded here from the raw content, because Laravel's input
 * middleware trims strings and would turn the account " ali" into "ali".
 */
class WalletController extends Controller
{
    private const ANSWERS = [
        Wallet::DONE => ['result' => 'done'],
        Wallet::BAD_AMOUNT => ['error' => 'The amount is not a valid positive whole number of cents.'],
        Wallet::NO_ACCOUNT => ['error' => 'No such account.'],
        Wallet::NOT_ENOUGH_MONEY => ['error' => 'Not enough money.'],
        Wallet::KEY_REUSED => ['error' => 'This key was already used for a different request.'],
    ];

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
        return response()->json(['accounts' => $this->wallet->balances()]);
    }

    public function reset(Request $request): JsonResponse
    {
        // For tests only: this erases everybody's money.
        abort_if(app()->isProduction(), 404);

        $body = json_decode($request->getContent());
        $accounts = $body instanceof stdClass ? ($body->accounts ?? null) : null;

        if (! $accounts instanceof stdClass) {
            return response()->json(['error' => 'The accounts are missing.'], 400);
        }

        $balances = (array) $accounts;

        foreach ($balances as $name => $balance) {
            if (! is_int($balance) || $balance < 0) {
                return response()->json(['error' => 'A balance is not a whole number of cents.'], 400);
            }

            if (mb_strlen((string) $name) > Wallet::MAX_NAME_LENGTH) {
                return response()->json(['error' => 'An account name is too long.'], 400);
            }
        }

        $this->wallet->reset($balances);

        return $this->state();
    }

    /**
     * @param  array{from?: string, to?: string}  $fields  Which body field names the account on each side
     */
    private function move(Request $request, string $operation, array $fields): JsonResponse
    {
        $key = $request->header('Idempotency-Key');

        if ($key === null || $key === '') {
            return response()->json(['error' => 'The Idempotency-Key header is missing.'], 400);
        }

        $body = json_decode($request->getContent(), true);

        if (is_array($body)) {
            // The order of the fields does not make it a different request.
            ksort($body);
            $fingerprint = $this->fingerprint($operation, $body);
        } else {
            $fingerprint = $this->fingerprint($operation, $request->getContent());
            $body = [];
        }

        $status = $this->wallet->move(
            $key,
            $fingerprint,
            array_map(fn (string $field): mixed => $body[$field] ?? null, $fields),
            $body['cents'] ?? null,
        );

        return response()->json(self::ANSWERS[$status], $status);
    }

    private function fingerprint(string $operation, array|string $body): string
    {
        // serialize() keeps 500, 500.0 and "500" apart.
        return hash('sha256', serialize([$operation, $body]));
    }
}
