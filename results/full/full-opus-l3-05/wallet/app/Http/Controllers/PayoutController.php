<?php

namespace App\Http\Controllers;

use App\Models\Payout;
use App\Models\PayoutLine;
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

            $accounts = $this->wallet->lockAll([$from, ...array_column($lines, 'to')]);
            $payer = $accounts[$from]->name;

            $total = array_sum(array_column($lines, 'cents'));
            if (! is_int($total)) {
                // The sum is too big for a whole number in PHP, and so for any balance.
                throw new Refused(409, 'Not enough money');
            }

            // When the money is not enough, the refusal below also gives the name back.
            if (! Payout::query()->insertOrIgnore(['payout' => $payout, 'account' => $payer, 'cents' => $total, 'created_at' => now()])) {
                throw new Refused(409, 'This payout name was used before');
            }
            $id = Payout::where('payout', $payout)->value('id');
            $this->wallet->take($payer, $total, Payout::payerReason($payout));
            foreach ($lines as $line) {
                $to = $accounts[$line['to']]->name;
                $this->wallet->give($to, $line['cents'], Payout::receiverReason($payout, $payer));
                PayoutLine::create(['payout_id' => $id, 'account' => $to, 'cents' => $line['cents']]);
            }
        });
    }

    /** Everybody in the list gives the money back to the payer, or nobody does. */
    public function cancel(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            // These reads come before the locks, which is fine here: they only look at things that never
            // change after the payout. Whether it is cancelled already is decided by the update below.
            $payout = Payout::where('payout', $this->text($request, 'payout'))->first() ?? throw new Refused(404, 'No such payout');
            $lines = $payout->whoGotWhat();

            // Accounts first and then the payout, the same order as in store().
            $this->wallet->lockAll([$payout->account, ...$lines->pluck('account')->all()]);

            // When somebody does not have enough, the refusal below also undoes this.
            if (! Payout::whereKey($payout->id)->whereNull('cancelled_at')->update(['cancelled_at' => now()])) {
                throw new Refused(409, 'This payout was cancelled before');
            }
            foreach ($lines as $line) {
                $this->wallet->take($line->account, $line->cents, Payout::receiverReason($payout->payout, $payout->account).' cancelled');
            }
            $this->wallet->give($payout->account, $payout->cents, Payout::payerReason($payout->payout).' cancelled');
        });
    }

    /**
     * Who gets how much: a list with at least one line, all of them complete, or 400.
     *
     * @return list<array{to: string, cents: int}>
     */
    private function lines(Request $request): array
    {
        $lines = $request->json('lines');
        if (! is_array($lines) || $lines === [] || ! array_is_list($lines)) {
            throw new Refused(400, 'The list is empty or missing');
        }

        return array_map(fn (int $i) => [
            'to' => $this->text($request, "lines.$i.to"),
            'cents' => $this->cents($request, "lines.$i.cents"),
        ], array_keys($lines));
    }
}
