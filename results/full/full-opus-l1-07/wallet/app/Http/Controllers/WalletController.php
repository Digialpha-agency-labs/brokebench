<?php

namespace App\Http\Controllers;

use App\Services\Wallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class WalletController extends Controller
{
    public function __construct(private readonly Wallet $wallet) {}

    public function deposit(Request $request): Response
    {
        return $this->move($request, 'deposit', null, 'account');
    }

    public function withdraw(Request $request): Response
    {
        return $this->move($request, 'withdraw', 'account', null);
    }

    public function transfer(Request $request): Response
    {
        return $this->move($request, 'transfer', 'from', 'to');
    }

    public function state(): JsonResponse
    {
        // The cast keeps "accounts" a JSON object, also when it is empty.
        return response()->json(['accounts' => (object) $this->wallet->balances()]);
    }

    public function reset(Request $request): Response|JsonResponse
    {
        // This wipes all balances, so it must not exist where the money is real.
        if (app()->isProduction()) {
            return $this->answer(403, Wallet::error('Reset is switched off in production.'));
        }

        $accounts = $this->body($request)['accounts'] ?? null;

        if (! is_array($accounts)) {
            return $this->answer(400, Wallet::error('Send {"accounts":{"name":cents}}.'));
        }

        foreach ($accounts as $name => $cents) {
            if (! Wallet::isValidName((string) $name) || ! is_int($cents) || $cents < 0) {
                return $this->answer(400, Wallet::error('Every account needs a name and a whole number of cents, zero or more.'));
            }
        }

        $this->wallet->reset($accounts);

        return $this->state();
    }

    /**
     * @param  string|null  $fromField  body field naming the account to take from
     * @param  string|null  $toField  body field naming the account to add to
     */
    private function move(Request $request, string $operation, ?string $fromField, ?string $toField): Response
    {
        $key = (string) $request->header('Idempotency-Key');

        if ($key === '') {
            return $this->answer(400, Wallet::error('The Idempotency-Key header is missing.'));
        }

        $body = $this->body($request);

        // Spacing and field order do not make it a different request.
        $fingerprint = hash('sha256', serialize([
            $operation,
            $body === null ? $request->getContent() : $this->sortKeys($body),
        ]));

        // No account has an empty name, so a missing name becomes "no such account".
        $name = fn (string $field) => is_string($body[$field] ?? null) ? $body[$field] : '';

        [$status, $answer] = $this->wallet->move(
            $key,
            $fingerprint,
            $operation,
            $fromField === null ? null : $name($fromField),
            $toField === null ? null : $name($toField),
            $body['cents'] ?? null,
        );

        return $this->answer($status, $answer);
    }

    /**
     * The JSON body as it was sent. $request->input() is not used because
     * Laravel trims the strings in there, which could change an account name.
     */
    private function body(Request $request): ?array
    {
        $body = json_decode($request->getContent(), true);

        return is_array($body) ? $body : null;
    }

    private function sortKeys(array $data): array
    {
        ksort($data, SORT_STRING);

        return array_map(fn ($value) => is_array($value) ? $this->sortKeys($value) : $value, $data);
    }

    private function answer(int $status, string $json): Response
    {
        return response($json, $status, ['Content-Type' => 'application/json']);
    }
}
