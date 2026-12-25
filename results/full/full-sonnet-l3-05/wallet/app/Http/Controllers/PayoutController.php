<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Entry;
use App\Models\Payout;
use App\Services\WalletService;
use App\Support\OnceOnly;
use App\Support\Refused;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PayoutController extends Controller
{
    public function __construct(private WalletService $wallet, private OnceOnly $once) {}

    /** One customer pays many, all of them or none. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $payout = $this->text($request, 'payout');
            $from = $this->text($request, 'from');
            $lines = $this->lines($request);

            $total = 0;
            foreach ($lines as [, $cents]) {
                // A sum beyond the largest integer is more than any account holds.
                if ($cents > PHP_INT_MAX - $total) {
                    throw new Refused(409, 'Not enough money');
                }
                $total += $cents;
            }

            $this->lock([$from, ...array_column($lines, 0)]);

            if (! Payout::query()->insertOrIgnore(['name' => $payout, 'account' => $from, 'cents' => $total, 'created_at' => now()])) {
                throw new Refused(409, 'This payout name was used before');
            }

            $this->wallet->take($from, $total, "payout $payout");
            foreach ($lines as [$to, $cents]) {
                $this->wallet->give($to, $cents, "payout $payout from $from");
            }
        });
    }

    /** Everybody gives back what they got and the payer gets it again, all of it or nothing. */
    public function cancel(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $payout = Payout::where('name', $this->text($request, 'payout'))->first()
                ?? throw new Refused(404, 'No such payout');

            // The book is the only record of who got what.
            $lines = Entry::where('reason', "payout {$payout->name} from {$payout->account}")
                ->where('cents', '>', 0)->orderBy('id')->get();
            if ((int) $lines->sum('cents') !== $payout->cents) {
                throw new Refused(409, 'The entries do not match this payout');
            }

            $this->lock([$payout->account, ...$lines->pluck('account')]);

            // Check and mark in one statement, so two requests cannot both cancel.
            if (! Payout::whereKey($payout->id)->whereNull('cancelled_at')->update(['cancelled_at' => now()])) {
                throw new Refused(409, 'This payout was cancelled before');
            }

            foreach ($lines as $line) {
                $this->wallet->take($line->account, $line->cents, "cancelled payout {$payout->name}");
            }
            $this->wallet->give($payout->account, $payout->cents, "cancelled payout {$payout->name}");
        });
    }

    /** Lock in one order, so payouts that share people do not deadlock each other. */
    private function lock(array $names): void
    {
        $accounts = [];
        foreach ($names as $name) {
            $accounts[$name] ??= $this->wallet->mustExist($name);
        }

        $ids = array_unique(array_column($accounts, 'id'));
        sort($ids);
        foreach ($ids as $id) {
            Account::whereKey($id)->lockForUpdate()->first();
        }
    }

    /** @return list<array{string, int}> who gets how much, or 400 */
    private function lines(Request $request): array
    {
        $lines = $request->json('lines');
        if (! is_array($lines) || ! array_is_list($lines) || $lines === []) {
            throw new Refused(400, 'The list is missing or empty');
        }

        return array_map(
            fn (int $i) => [$this->text($request, "lines.$i.to"), $this->cents($request, "lines.$i.cents")],
            array_keys($lines),
        );
    }
}
