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
        return $this->answer(404);
    }

    private function book(array $names, ?string $from, ?string $to, int|float $cents): int
    {
        $balance = DB::table('accounts')->whereIn('name', $names)->orderBy('name')->lockForUpdate()->pluck('cents', 'name')->all();
        if (count($balance) !== count($names)) {
            return 404;
        }
        if ($from !== null && $balance[$from] < $cents) {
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
