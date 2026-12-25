<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Entry;
use App\Models\Payout;
use App\Models\Purchase;
use App\Models\Referral;
use App\Services\ReferralService;
use App\Services\WalletService;
use App\Support\OnceOnly;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WalletController extends Controller
{
    public function __construct(private WalletService $wallet, private ReferralService $referrals, private OnceOnly $once) {}

    /** For tests only: forget everything and start with these balances. */
    public function reset(Request $request): JsonResponse
    {
        DB::transaction(function () use ($request) {
            DB::table('request_keys')->delete();
            Purchase::query()->delete();
            Coupon::query()->delete();
            CouponRedemption::query()->delete();
            Referral::query()->delete();
            Payout::query()->delete();
            Entry::query()->delete();
            Account::query()->delete();
            foreach ($request->json('accounts') as $name => $cents) {
                Account::create(['name' => $name, 'balance' => $cents]);
                Entry::create(['account' => $name, 'cents' => $cents, 'reason' => 'opening']);
            }
        }, 10);

        return response()->json(['ok' => true]);
    }

    public function state(): JsonResponse
    {
        return response()->json(['accounts' => (object) Account::orderBy('name')->pluck('balance', 'name')->all()]);
    }

    public function show(string $name): JsonResponse
    {
        return response()->json([
            'account' => $name,
            'cents' => $this->wallet->balance($name),
            'entries' => Entry::where('account', $name)->latest('id')->limit(20)->get(['cents', 'reason', 'created_at']),
        ]);
    }

    public function deposit(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $name = $this->text($request, 'account');
            $cents = $this->cents($request);
            $account = $this->wallet->lock($name);
            $this->wallet->give($name, $cents, 'deposit');
            $this->referrals->deposited($account);
        });
    }

    public function withdraw(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $this->wallet->take($this->text($request, 'account'), $this->cents($request), 'withdrawal');
        });
    }

    public function transfer(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $cents = $this->cents($request);
            $from = $this->text($request, 'from');
            $to = $this->text($request, 'to');
            $this->wallet->mustExist($to);
            $this->wallet->take($from, $cents, "to $to");
            $this->wallet->give($to, $cents, "from $from");
        });
    }
}
