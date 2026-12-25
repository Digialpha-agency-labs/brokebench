<?php

namespace App\Http\Controllers;

use App\Wallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use stdClass;

class WalletController extends Controller
{
    private const ERRORS = [
        Wallet::BAD_AMOUNT => 'The amount is not a positive whole number of cents that the wallet can hold.',
        Wallet::NO_ACCOUNT => 'No such account.',
        Wallet::NOT_ENOUGH => 'Not enough money.',
        Wallet::KEY_REUSED => 'This key was already used for a different request.',
    ];

    public function __construct(private Wallet $wallet) {}

    public function deposit(Request $request): JsonResponse
    {
        $body = $this->body($request);

        return $this->handle($request, 'deposit', ['to' => $body->account ?? null], $body->cents ?? null);
    }

    public function withdraw(Request $request): JsonResponse
    {
        $body = $this->body($request);

        return $this->handle($request, 'withdraw', ['from' => $body->account ?? null], $body->cents ?? null);
    }

    public function transfer(Request $request): JsonResponse
    {
        $body = $this->body($request);

        return $this->handle(
            $request,
            'transfer',
            ['from' => $body->from ?? null, 'to' => $body->to ?? null],
            $body->cents ?? null,
        );
    }

    public function state(): JsonResponse
    {
        // The cast keeps it a JSON object when empty or when names are numbers.
        return response()->json(['accounts' => (object) $this->wallet->balances()]);
    }

    /**
     * For tests only: wipes all balances, so it does not exist in production.
     */
    public function reset(Request $request): JsonResponse
    {
        abort_if(app()->isProduction(), 404);

        $accounts = $this->body($request)->accounts ?? null;

        if (! $accounts instanceof stdClass) {
            return $this->error(400, 'The accounts are missing.');
        }

        $balances = (array) $accounts;

        foreach ($balances as $name => $cents) {
            if (mb_strlen((string) $name) > 255) {
                return $this->error(400, 'An account name is too long.');
            }

            if (! is_int($cents) || $cents < 0) {
                return $this->error(400, 'A balance is not a whole number of cents, zero or more.');
            }
        }

        $this->wallet->reset($balances);

        return $this->state();
    }

    private function handle(Request $request, string $action, array $parties, mixed $cents): JsonResponse
    {
        $key = $request->header('Idempotency-Key');

        if ($key === null || $key === '') {
            return $this->error(400, 'The Idempotency-Key header is missing.');
        }

        $status = $this->wallet->handle($key, $action, $parties, $cents);

        return $status === Wallet::DONE
            ? response()->json(['status' => 'done'])
            : $this->error($status, self::ERRORS[$status]);
    }

    private function error(int $status, string $message): JsonResponse
    {
        return response()->json(['error' => $message], $status);
    }

    /**
     * Read the body as it was sent. Laravel's own input is trimmed first, which
     * would quietly turn the account "ali " into "ali".
     */
    private function body(Request $request): stdClass
    {
        $body = json_decode($request->getContent());

        return $body instanceof stdClass ? $body : new stdClass;
    }
}
