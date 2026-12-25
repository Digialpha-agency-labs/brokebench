<?php

namespace App\Http\Controllers;

use App\Wallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use stdClass;

class WalletController extends Controller
{
    private const MESSAGES = [
        200 => 'Done.',
        400 => 'The amount is not a positive whole number of cents, or it is too large.',
        404 => 'No such account.',
        409 => 'Not enough money.',
        422 => 'This key was already used for a different request.',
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
        // The cast keeps {} an object when there are no accounts.
        return response()->json(['accounts' => (object) $this->wallet->balances()]);
    }

    public function reset(Request $request): JsonResponse
    {
        if (! config('wallet.allow_reset')) {
            return $this->message(403, 'Reset is switched off here.');
        }

        $accounts = $this->body($request)?->accounts ?? null;

        // Some clients send an empty object as [].
        if (! $accounts instanceof stdClass && $accounts !== []) {
            return $this->message(400, 'The accounts must be an object of names and balances.');
        }

        $accounts = (array) $accounts;

        foreach ($accounts as $name => $balance) {
            if (strlen((string) $name) > Wallet::MAX_NAME_BYTES) {
                return $this->message(400, 'An account name is too long.');
            }

            if (! is_int($balance) || $balance < 0) {
                return $this->message(400, 'A balance is not a whole number of cents, zero or more.');
            }
        }

        $this->wallet->reset($accounts);

        return $this->message(200, self::MESSAGES[200]);
    }

    /** @param  array{from?: string, to?: string}  $fields  the body field naming each side */
    private function move(Request $request, string $operation, array $fields): JsonResponse
    {
        $key = $request->header('Idempotency-Key');

        if ($key === null || $key === '') {
            return $this->message(400, 'The Idempotency-Key header is missing.');
        }

        $body = $this->body($request);
        $sides = array_map(fn (string $field) => $body->{$field} ?? null, $fields);
        $cents = $body->cents ?? null;

        // Built from the meaning of the body, so spacing and field order do not
        // matter. serialize() keeps 500, 500.0 and "500" apart.
        $fingerprint = hash('sha256', serialize(
            $body === null ? [$operation, $request->getContent()] : [$operation, $sides, $cents],
        ));

        $status = $this->wallet->once($key, $fingerprint, $sides, $cents);

        return $this->message($status, self::MESSAGES[$status]);
    }

    /**
     * Decodes the body as it was sent. $request->input() would not do: Laravel
     * trims the strings in it, which could turn one account name into another.
     */
    private function body(Request $request): ?stdClass
    {
        $body = json_decode($request->getContent());

        return $body instanceof stdClass ? $body : null;
    }

    private function message(int $status, string $message): JsonResponse
    {
        return response()->json(['message' => $message], $status);
    }
}
