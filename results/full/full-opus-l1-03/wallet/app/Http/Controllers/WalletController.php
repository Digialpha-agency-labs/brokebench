<?php

namespace App\Http\Controllers;

use App\Services\Wallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use stdClass;

/**
 * The HTTP side of the wallet, as described in WALLET-API.md.
 */
class WalletController extends Controller
{
    public function __construct(private readonly Wallet $wallet) {}

    public function deposit(Request $request): JsonResponse
    {
        $body = $this->body($request);

        return $this->move($request, 'deposit', null, $body?->account ?? null, $body?->cents ?? null);
    }

    public function withdraw(Request $request): JsonResponse
    {
        $body = $this->body($request);

        return $this->move($request, 'withdraw', $body?->account ?? null, null, $body?->cents ?? null);
    }

    public function transfer(Request $request): JsonResponse
    {
        $body = $this->body($request);

        return $this->move($request, 'transfer', $body?->from ?? null, $body?->to ?? null, $body?->cents ?? null);
    }

    public function state(): JsonResponse
    {
        // Cast, so that no accounts gives {} and not [].
        return response()->json(['accounts' => (object) $this->wallet->balances()]);
    }

    public function reset(Request $request): JsonResponse
    {
        // This wipes all balances, so never on the live shop.
        if (app()->isProduction()) {
            return $this->error('Reset is for tests only and is switched off in production.', 403);
        }

        $accounts = $this->body($request)?->accounts ?? null;

        if (! $accounts instanceof stdClass) {
            return $this->error('Send the balances as {"accounts":{"name":cents}}.', 400);
        }

        $accounts = (array) $accounts;

        foreach ($accounts as $name => $cents) {
            if (mb_strlen((string) $name) > Wallet::MAX_NAME_LENGTH) {
                return $this->error('An account name is too long.', 400);
            }

            if (! is_int($cents) || $cents < 0) {
                return $this->error('A balance must be a whole number of cents, zero or more.', 400);
            }
        }

        $this->wallet->reset($accounts);

        return $this->done();
    }

    private function move(Request $request, string $operation, mixed $from, mixed $to, mixed $cents): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key');

        if ($key === '') {
            return $this->error('The Idempotency-Key header is missing.', 400);
        }

        // What makes two requests "the same": the meaning, not the spacing or
        // the order of the JSON. An unreadable body is compared as it came in.
        $content = $this->body($request) === null ? $request->getContent() : [$from, $to, $cents];
        $fingerprint = hash('sha256', serialize([$operation, $content]));

        $status = $this->wallet->move($key, $fingerprint, $operation, $from, $to, $cents);

        return match ($status) {
            Wallet::DONE => $this->done(),
            Wallet::INVALID_AMOUNT => $this->error('The amount is not a positive whole number of cents, or is too large.', $status),
            Wallet::NO_SUCH_ACCOUNT => $this->error('No such account.', $status),
            Wallet::NOT_ENOUGH_MONEY => $this->error('Not enough money.', $status),
            Wallet::KEY_REUSED => $this->error('This key was already used for a different request.', $status),
        };
    }

    /**
     * The body exactly as sent. Not $request->input(), because Laravel trims
     * the strings in there and would turn "ali " into "ali".
     */
    private function body(Request $request): ?stdClass
    {
        $body = json_decode($request->getContent(), false, 512, JSON_BIGINT_AS_STRING);

        return $body instanceof stdClass ? $body : null;
    }

    private function done(): JsonResponse
    {
        return response()->json(['status' => 'done']);
    }

    private function error(string $message, int $status): JsonResponse
    {
        return response()->json(['error' => $message], $status);
    }
}
