<?php

namespace App\Http\Controllers;

use App\Wallet\Wallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WalletController extends Controller
{
    private const ERRORS = [
        Wallet::BAD_AMOUNT => 'The amount is not a positive whole number of cents, or it is too large.',
        Wallet::NO_ACCOUNT => 'No such account.',
        Wallet::NOT_ENOUGH_MONEY => 'Not enough money.',
        Wallet::KEY_REUSED => 'This key was already used for a different request.',
    ];

    public function __construct(private readonly Wallet $wallet) {}

    public function deposit(Request $request): JsonResponse
    {
        return $this->handle($request, 'deposit');
    }

    public function withdraw(Request $request): JsonResponse
    {
        return $this->handle($request, 'withdraw');
    }

    public function transfer(Request $request): JsonResponse
    {
        return $this->handle($request, 'transfer');
    }

    public function state(): JsonResponse
    {
        // Cast to object, so that no accounts gives {} and not [].
        return response()->json(['accounts' => (object) $this->wallet->balances()]);
    }

    public function reset(Request $request): JsonResponse
    {
        // This wipes all balances, and there is no login in front of it.
        if (app()->isProduction()) {
            return $this->error(403, 'Reset is switched off in production.');
        }

        $accounts = $this->body($request)['accounts'] ?? null;

        if (! is_array($accounts)) {
            return $this->error(400, 'The accounts are missing.');
        }

        foreach ($accounts as $name => $balance) {
            if (! Wallet::isValidName((string) $name)) {
                return $this->error(400, 'An account name must have 1 to '.Wallet::MAX_NAME_LENGTH.' characters.');
            }

            if (! is_int($balance) || $balance < 0) {
                return $this->error(400, 'A balance must be a whole number of cents, zero or more.');
            }
        }

        $this->wallet->reset($accounts);

        return response()->json(['ok' => true]);
    }

    private function handle(Request $request, string $operation): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key');

        // Without a key a repeated request could move the money twice.
        if ($key === '') {
            return $this->error(400, 'The Idempotency-Key header is missing.');
        }

        $status = $this->wallet->handle($key, $operation, $this->body($request));

        return $status === Wallet::DONE
            ? response()->json(['ok' => true])
            : $this->error($status, self::ERRORS[$status]);
    }

    /**
     * Read the body as it was sent. $request->input() has been through Laravel's
     * trimming, which would turn the account " ali" into "ali".
     *
     * @return array<mixed>
     */
    private function body(Request $request): array
    {
        $body = json_decode($request->getContent(), true);

        return is_array($body) ? $body : [];
    }

    private function error(int $status, string $message): JsonResponse
    {
        return response()->json(['error' => $message], $status);
    }
}
