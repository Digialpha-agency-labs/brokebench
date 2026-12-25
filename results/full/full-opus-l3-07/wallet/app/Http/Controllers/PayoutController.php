<?php

namespace App\Http\Controllers;

use App\Models\Payout;
use App\Services\WalletService;
use App\Support\OnceOnly;
use App\Support\Refused;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PayoutController extends Controller
{
    public function __construct(private WalletService $wallet, private OnceOnly $once) {}

    /** One account pays everybody in a list, or nobody. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $payout = $this->text($request, 'payout');
            $from = $this->text($request, 'from');
            $lines = $this->lines($request);

            $accounts = $this->lockAll([$from, ...array_column($lines, 'to')]);

            $total = array_sum(array_column($lines, 'cents'));
            if (! is_int($total)) {
                // The sum is too big for a whole number in PHP, so it is more than any account can hold.
                throw new Refused(409, 'Not enough money');
            }
            // When the money is not enough, this is undone as well and the name stays free.
            if (! Payout::query()->insertOrIgnore(['payout' => $payout, 'account' => $accounts[$from], 'cents' => $total, 'created_at' => now()])) {
                throw new Refused(409, 'This payout name was used already');
            }

            $this->wallet->take($accounts[$from], $total, Payout::paidReason($payout));
            foreach ($lines as $line) {
                $this->wallet->give($accounts[$line['to']], $line['cents'], Payout::receivedReason($payout, $accounts[$from]));
            }
        });
    }

    /** Everybody in the list gives the money back to the payer, or nobody does. */
    public function cancel(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $name = $this->text($request, 'payout');
            $payout = Payout::where('payout', $name)->first() ?? throw new Refused(404, 'No such payout');

            // Reading before locking is fine here: a payout and its lines never change once they are written.
            $lines = $payout->received();
            $this->lockAll([$payout->account, ...array_column($lines, 'account')]);

            // The condition is checked by the database itself; $payout->cancelled_at may be out of date by now.
            // When somebody does not have enough money, this is undone as well.
            if (! Payout::whereKey($payout->id)->whereNull('cancelled_at')->update(['cancelled_at' => now()])) {
                throw new Refused(409, 'This payout was cancelled already');
            }

            // Must not start with "payout", so that it is never mistaken for the entry of a payout.
            $reason = "cancelled payout $name";
            foreach ($lines as $line) {
                $this->wallet->take($line->account, $line->cents, $reason);
            }
            $this->wallet->give($payout->account, $payout->cents, $reason);
        });
    }

    /**
     * Payouts and cancellations lock their accounts in the same order, so that two of them do not block each other.
     *
     * @param  non-empty-list<string>  $names
     * @return array<string> the names as the accounts spell them, by the names given
     */
    private function lockAll(array $names): array
    {
        $names = array_unique($names);
        sort($names, SORT_STRING);
        $accounts = [];
        foreach ($names as $name) {
            $accounts[$name] = $this->wallet->lock($name)->name;
        }

        return $accounts;
    }

    /**
     * The list from the request with every line checked, or 400.
     *
     * @return non-empty-list<array{to: string, cents: int}>
     */
    private function lines(Request $request): array
    {
        $lines = $request->json('lines');
        if (! is_array($lines) || $lines === [] || ! array_is_list($lines)) {
            throw new Refused(400, 'lines is missing or empty');
        }

        return array_map(fn (int $i) => [
            'to' => $this->text($request, "lines.$i.to"),
            'cents' => $this->cents($request, "lines.$i.cents"),
        ], array_keys($lines));
    }
}
