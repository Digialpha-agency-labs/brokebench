<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Entry;
use App\Models\Purchase;
use App\Support\FamilyBudget;
use App\Support\OnceOnly;
use App\Support\Refused;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WalletController extends Controller
{
    public function __construct(private OnceOnly $once) {}

    /** For tests only: forget everything and start with these balances. */
    public function reset(Request $request): JsonResponse
    {
        DB::transaction(function () use ($request) {
            DB::table('request_keys')->delete();
            DB::table('families')->delete();
            DB::table('family_members')->delete();
            Purchase::query()->delete();
            Entry::query()->delete();
            Account::query()->delete();
            foreach ($request->json('accounts') as $name => $cents) {
                Account::create(['name' => $name])->entries()->create(['kind' => 'opening', 'cents' => $cents]);
            }
        }, 10);

        return response()->json(['ok' => true]);
    }

    public function state(): JsonResponse
    {
        $accounts = Account::orderBy('name')->withSum('entries', 'cents')->get();

        return response()->json(['accounts' => (object) $accounts->mapWithKeys(fn ($a) => [$a->name => (int) $a->entries_sum_cents])->all()]);
    }

    public function show(string $name): JsonResponse
    {
        $account = Account::where('name', $name)->first() ?? throw new Refused(404, 'No such account');

        return response()->json([
            'account' => $name,
            'cents' => $account->balance(),
            'entries' => $account->entries()->latest('id')->limit(20)->get(['kind', 'cents', 'created_at']),
        ]);
    }

    public function deposit(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $cents = $this->cents($request);
            $name = $this->text($request, 'account');
            $account = Account::hold($name)[$name];
            $account->entries()->create(['kind' => 'deposit', 'cents' => $cents]);
        });
    }

    public function withdraw(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $cents = $this->cents($request);
            $name = $this->text($request, 'account');
            $family = FamilyBudget::hold($name);
            $account = Account::hold($name)[$name];
            FamilyBudget::check($family, $cents);
            if ($account->balance() < $cents) {
                throw new Refused(409, 'Not enough money');
            }
            $account->entries()->create(['kind' => 'withdrawal', 'cents' => -$cents]);
        });
    }

    public function transfer(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $cents = $this->cents($request);
            $from = $this->text($request, 'from');
            $to = $this->text($request, 'to');
            $accounts = Account::hold($from, $to);
            if ($accounts[$from]->balance() < $cents) {
                throw new Refused(409, 'Not enough money');
            }
            $accounts[$from]->entries()->create(['kind' => 'transfer', 'cents' => -$cents]);
            $accounts[$to]->entries()->create(['kind' => 'transfer', 'cents' => $cents]);
        });
    }
}
