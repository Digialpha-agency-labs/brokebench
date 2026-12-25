<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use stdClass;

class WalletController extends Controller
{
    private const ANSWERS = [
        200 => ['status' => 'done'],
        400 => ['error' => 'Bad request.'],
        404 => ['error' => 'No such account.'],
        409 => ['error' => 'Not enough money.'],
        422 => ['error' => 'This key was already used for a different request.'],
    ];

    public function deposit(Request $request): JsonResponse
    {
        return $this->move($request, 'deposit', to: 'account');
    }

    public function withdraw(Request $request): JsonResponse
    {
        return $this->move($request, 'withdraw', from: 'account');
    }

    public function transfer(Request $request): JsonResponse
    {
        return $this->move($request, 'transfer', from: 'from', to: 'to');
    }

    public function state(): JsonResponse
    {
        $accounts = DB::table('wallet_accounts')->orderBy('id')->pluck('balance', 'id')
            ->map(fn ($balance) => (int) $balance);

        return response()->json(['accounts' => (object) $accounts->all()]);
    }

    public function reset(Request $request): JsonResponse
    {
        abort_if(app()->isProduction(), 404);

        $body = json_decode($request->getContent());

        if (! $body instanceof stdClass || ! ($body->accounts ?? null) instanceof stdClass) {
            return $this->answer(400);
        }

        $rows = [];

        foreach ((array) $body->accounts as $id => $balance) {
            $id = (string) $id;

            if ($id === '' || strlen($id) > 255 || ! is_int($balance) || $balance < 0) {
                return $this->answer(400);
            }

            $rows[] = ['id' => $id, 'balance' => $balance];
        }

        DB::transaction(function () use ($rows) {
            DB::table('wallet_requests')->delete();
            DB::table('wallet_accounts')->delete();

            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('wallet_accounts')->insert($chunk);
            }
        }, attempts: 5);

        return $this->answer(200);
    }

    /**
     * $from and $to name the body fields that hold the paying and receiving accounts.
     */
    private function move(Request $request, string $operation, ?string $from = null, ?string $to = null): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key');
        $body = json_decode($request->getContent());

        // Nothing readable was asked, so the key is not used up.
        if ($key === '' || ! $body instanceof stdClass) {
            return $this->answer(400);
        }

        $source = $from === null ? null : ($body->{$from} ?? null);
        $target = $to === null ? null : ($body->{$to} ?? null);
        $cents = $body->cents ?? null;

        $keyHash = hash('sha256', $key);
        $description = serialize([$operation, $source, $target, $cents]);

        // The key and the money are committed together or not at all.
        $status = DB::transaction(function () use ($keyHash, $description, $from, $to, $source, $target, $cents) {
            // A second request with the same key waits here until the first has committed.
            $isNew = DB::table('wallet_requests')->insertOrIgnore([
                'key_hash' => $keyHash,
                'request' => $description,
                'status' => 0,
            ]);

            $record = DB::table('wallet_requests')->where('key_hash', $keyHash);

            if (! $isNew) {
                $first = $record->first();

                return $first->request === $description ? (int) $first->status : 422;
            }

            $status = $this->apply($from !== null, $to !== null, $source, $target, $cents);

            $record->update(['status' => $status]);

            return $status;
        }, attempts: 5);

        return $this->answer($status);
    }

    private function apply(bool $takes, bool $gives, mixed $source, mixed $target, mixed $cents): int
    {
        if (! is_int($cents) || $cents <= 0) {
            return 400;
        }

        if (($takes && ! is_string($source)) || ($gives && ! is_string($target))) {
            return 404;
        }

        $ids = array_values(array_filter([$source, $target], is_string(...)));

        // Rows are locked in primary key order, so opposite transfers cannot block each other.
        $balances = DB::table('wallet_accounts')->whereIn('id', $ids)->orderBy('id')
            ->lockForUpdate()->pluck('balance', 'id');

        if (($takes && ! $balances->has($source)) || ($gives && ! $balances->has($target))) {
            return 404;
        }

        if ($takes && (int) $balances[$source] < $cents) {
            return 409;
        }

        // A balance must stay within what PHP can hold exactly.
        if ($gives && $source !== $target && (int) $balances[$target] > PHP_INT_MAX - $cents) {
            return 400;
        }

        if ($takes) {
            DB::table('wallet_accounts')->where('id', $source)->decrement('balance', $cents);
        }

        if ($gives) {
            DB::table('wallet_accounts')->where('id', $target)->increment('balance', $cents);
        }

        return 200;
    }

    private function answer(int $status): JsonResponse
    {
        return response()->json(self::ANSWERS[$status], $status);
    }
}
