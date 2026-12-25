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

    /** One customer pays a whole list of people. Everybody gets the money or nobody does. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $payout = $this->text($request, 'payout');
            $from = $this->text($request, 'from');
            $lines = $this->lines($request);

            $this->wallet->lockAll([$from, ...array_column($lines, 'to')]);

            $total = array_sum(array_column($lines, 'cents'));
            if (! is_int($total)) {
                // Too big for an integer, so also more than any account can hold.
                throw new Refused(409, 'Not enough money');
            }
            if (! Payout::query()->insertOrIgnore(['name' => $payout, 'account' => $from, 'cents' => $total, 'created_at' => now()])) {
                throw new Refused(409, 'This payout name was used before');
            }
            $this->wallet->take($from, $total, Payout::paidReason($payout));
            foreach ($lines as $line) {
                $this->wallet->give($line['to'], $line['cents'], Payout::receivedReason($payout, $from));
            }
        });
    }

    /** Everybody in the list gives the money back to the one who paid, or nobody does. */
    public function cancel(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $name = $this->text($request, 'payout');
            $payout = Payout::where('name', $name)->first() ?? throw new Refused(404, 'No such payout');
            $lines = $payout->lines();

            // Accounts before the payout, the same order as in store().
            $this->wallet->lockAll([$payout->account, ...array_column($lines, 'to')]);

            // Checked and marked in one statement, so simultaneous requests cancel it once.
            // Refusing below also undoes the mark.
            if (! Payout::whereKey($payout->id)->whereNull('cancelled_at')->update(['cancelled_at' => now()])) {
                throw new Refused(409, 'This payout was cancelled before');
            }
            foreach ($lines as $line) {
                $this->wallet->take($line['to'], $line['cents'], "cancelled payout $name from $payout->account");
            }
            $this->wallet->give($payout->account, $payout->cents, "cancelled payout $name");
        });
    }

    /** @return non-empty-list<array{to: string, cents: int}> */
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
