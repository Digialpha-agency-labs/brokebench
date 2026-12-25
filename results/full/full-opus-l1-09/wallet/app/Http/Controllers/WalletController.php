<?php

namespace App\Http\Controllers;

use App\Wallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WalletController extends Controller
{
    private const array MESSAGES = [
        Wallet::DONE => 'Done.',
        Wallet::INVALID_AMOUNT => 'The amount is not acceptable: it must be a positive whole number of cents.',
        Wallet::NO_SUCH_ACCOUNT => 'No such account.',
        Wallet::NOT_ENOUGH_MONEY => 'Not enough money.',
        Wallet::KEY_REUSED => 'This Idempotency-Key was already used for a different request.',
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
        // The cast keeps this a JSON object when it is empty or the names are numbers.
        return response()->json(['accounts' => (object) $this->wallet->balances()]);
    }

    public function reset(Request $request): JsonResponse
    {
        abort_if(app()->environment('production'), 403, 'Reset is for tests only.');

        $accounts = $this->body($request)['accounts'] ?? null;

        abort_unless(is_array($accounts), 400, 'The accounts are missing.');

        foreach ($accounts as $name => $balance) {
            abort_if(strlen((string) $name) > 255, 400, 'An account name is too long.');
            abort_unless(is_int($balance) && $balance >= 0, 400, 'A balance is not a whole number of cents, zero or more.');
        }

        $this->wallet->reset($accounts);

        return response()->json(['message' => self::MESSAGES[Wallet::DONE]]);
    }

    /**
     * @param  array<string, string>  $sides  side of the movement => name of the body field holding the account
     */
    private function move(Request $request, string $operation, array $sides): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key');

        abort_if($key === '', 400, 'The Idempotency-Key header is missing.');

        $body = $this->body($request);

        $status = $this->wallet->move(
            $key,
            $operation,
            array_map(fn (string $field): mixed => $body[$field] ?? null, $sides),
            $body['cents'] ?? null,
        );

        return response()->json(['message' => self::MESSAGES[$status]], $status);
    }

    /**
     * The JSON exactly as it was sent. Laravel's own input has been trimmed
     * by middleware and depends on the Content-Type header.
     */
    private function body(Request $request): array
    {
        $body = json_decode($request->getContent(), true);

        return is_array($body) ? $body : [];
    }
}
