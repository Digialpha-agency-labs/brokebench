<?php

namespace App\Http\Controllers;

use App\Services\Wallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class WalletController extends Controller
{
    private const MESSAGES = [
        Wallet::DONE => 'Done.',
        Wallet::BAD_AMOUNT => 'The amount is not a positive whole number of cents that the account can hold.',
        Wallet::NO_ACCOUNT => 'No such account.',
        Wallet::NOT_ENOUGH => 'Not enough money.',
        Wallet::KEY_REUSED => 'This key was already used for a different request.',
    ];

    public function __construct(private readonly Wallet $wallet) {}

    public function deposit(Request $request): JsonResponse
    {
        return $this->handle('deposit', $request);
    }

    public function withdraw(Request $request): JsonResponse
    {
        return $this->handle('withdraw', $request);
    }

    public function transfer(Request $request): JsonResponse
    {
        return $this->handle('transfer', $request);
    }

    public function state(): JsonResponse
    {
        // Forced to an object, so no accounts gives {} and names like "0" stay names.
        return response()->json(['accounts' => $this->wallet->balances()], 200, [], JSON_FORCE_OBJECT);
    }

    public function reset(Request $request): JsonResponse
    {
        if (! config('wallet.allow_reset')) {
            return $this->answer(403, 'Reset is switched off.');
        }

        $body = $this->body($request);
        $accounts = is_array($body) ? ($body['accounts'] ?? null) : null;

        if (! is_array($accounts)) {
            return $this->answer(400, 'The accounts are missing.');
        }

        try {
            $this->wallet->reset($accounts);
        } catch (InvalidArgumentException $e) {
            return $this->answer(400, $e->getMessage());
        }

        return $this->answer(200, self::MESSAGES[Wallet::DONE]);
    }

    private function handle(string $operation, Request $request): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key');

        if ($key === '') {
            return $this->answer(400, 'The Idempotency-Key header is missing.');
        }

        $status = $this->wallet->handle($operation, $key, $this->body($request));

        return $this->answer($status, self::MESSAGES[$status]);
    }

    /**
     * Read the body as it was sent. Laravel's own input has already been changed
     * by then: it trims strings, which could turn one account name into another.
     */
    private function body(Request $request): mixed
    {
        $raw = $request->getContent();

        return json_decode($raw, true) ?? $raw;
    }

    private function answer(int $status, string $message): JsonResponse
    {
        return response()->json(['message' => $message], $status);
    }
}
