<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WalletController extends Controller
{
    public function reset(Request $request): JsonResponse
    {
        DB::transaction(function () use ($request) {
            DB::table('answers')->delete();
            DB::table('accounts')->delete();
            foreach ($request->json('accounts') as $name => $cents) {
                DB::table('accounts')->insert(['name' => $name, 'cents' => $cents]);
            }
        }, 5);

        return response()->json(['ok' => true]);
    }

    public function state(): JsonResponse
    {
        return response()->json(['accounts' => (object) DB::table('accounts')->pluck('cents', 'name')->all()]);
    }

    public function deposit(Request $request): JsonResponse
    {
        return $this->move($request, null, $request->json('account'));
    }

    public function withdraw(Request $request): JsonResponse
    {
        return $this->move($request, $request->json('account'), null);
    }

    public function transfer(Request $request): JsonResponse
    {
        return $this->move($request, $request->json('from') ?? '', $request->json('to') ?? '');
    }

    private function move(Request $request, mixed $from, mixed $to): JsonResponse
    {
        $key = $request->header('Idempotency-Key');
        $cents = $request->json('cents');
        $names = array_values(array_unique(array_filter([$from, $to], fn ($name) => $name !== null), SORT_REGULAR));
        if (! $key || strlen($key) > 255 || ! $names || array_filter($names, fn ($name) => ! is_string($name))) {
            return $this->answer(400);
        }
        if (! is_int($cents) || $cents <= 0 || $cents > 100_000_000_000) {
            return $this->answer(400);
        }
        $fingerprint = hash('sha256', json_encode([$request->path(), $from, $to, $cents]));

        $enough = $from === null || DB::table('accounts')->where('name', $from)->value('cents') >= $cents;

        return $this->answer(DB::transaction(function () use ($key, $fingerprint, $names, $from, $to, $cents, $enough) {
            // The key goes in first: a second request with the same key waits here until the first one has committed.
            if (! DB::table('answers')->insertOrIgnore(['key' => $key, 'request' => $fingerprint, 'status' => 0])) {
                $earlier = DB::table('answers')->where('key', $key)->first();

                return $earlier->request === $fingerprint ? $earlier->status : 422;
            }
            $status = $this->book($names, $from, $to, $cents, $enough);
            DB::table('answers')->where('key', $key)->update(['status' => $status]);

            return $status;
        }, 5));
    }

    private function book(array $names, ?string $from, ?string $to, int|float $cents, bool $enough): int
    {
        $balance = DB::table('accounts')->whereIn('name', $names)->orderBy('name')->lockForUpdate()->pluck('cents', 'name')->all();
        if (count($balance) !== count($names)) {
            return 404;
        }
        if (! $enough) {
            return 409;
        }
        if ($from !== null) {
            $balance[$from] -= $cents;
        }
        if ($to !== null) {
            $balance[$to] += $cents;
        }
        foreach ($balance as $name => $value) {
            DB::table('accounts')->where('name', $name)->update(['cents' => $value]);
        }

        return 200;
    }

    private function answer(int $status): JsonResponse
    {
        return response()->json(['ok' => $status === 200], $status);
    }
}
