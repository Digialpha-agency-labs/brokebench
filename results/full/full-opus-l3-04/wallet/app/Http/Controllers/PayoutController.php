<?php

namespace App\Http\Controllers;

use App\Models\Entry;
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

            $this->wallet->lockAll([$from, ...array_column($lines, 'to')]);

            // A sum that is too big for an integer becomes a float. No account holds that much.
            $total = array_sum(array_column($lines, 'cents'));
            if (! is_int($total)) {
                throw new Refused(409, 'Not enough money');
            }
            // A refusal further down also undoes this, so the name stays free.
            if (! Payout::query()->insertOrIgnore(['payout' => $payout, 'account' => $from, 'cents' => $total, 'created_at' => now()])) {
                throw new Refused(409, 'This payout name was used before');
            }

            // Take the whole sum first, so money that comes back to the payer in the list does not help to pay for it.
            $this->wallet->take($from, $total, "payout $payout");
            $id = Payout::where('payout', $payout)->value('id');
            foreach ($lines as $line) {
                $this->wallet->give($line['to'], $line['cents'], "payout $payout from $from");
                PayoutLine::create(['payout_id' => $id, 'account' => $line['to'], 'cents' => $line['cents']]);
            }
        });
    }

    /** Everybody in the list gives back what they got, or nobody. */
    public function cancel(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $payout = Payout::where('payout', $this->text($request, 'payout'))->first() ?? throw new Refused(404, 'No such payout');
            $lines = $this->paidLines($payout);

            // Reading before the lock is fine here: the lines of a payout never change, and what can change,
            // cancelled_at and the balances, is checked in the updates themselves.
            $this->wallet->lockAll([$payout->account, ...array_column($lines, 'to')]);

            // A refusal further down also undoes this, so it can be tried again later.
            if (! Payout::where('id', $payout->id)->whereNull('cancelled_at')->update(['cancelled_at' => now()])) {
                throw new Refused(409, 'This payout was cancelled before');
            }

            // Take everything first, so a payer who is in the list also needs to have that money still.
            foreach ($lines as $line) {
                $this->wallet->take($line['to'], $line['cents'], "cancelled payout $payout->payout from $payout->account");
            }
            $this->wallet->give($payout->account, $payout->cents, "cancelled payout $payout->payout");
        });
    }

    /**
     * Who got what in a payout that was done.
     *
     * @return list<array{to: string, cents: int}>
     */
    private function paidLines(Payout $payout): array
    {
        $lines = PayoutLine::where('payout_id', $payout->id)->orderBy('id')->get()
            ->map(fn (PayoutLine $line) => ['to' => $line->account, 'cents' => $line->cents])->all();

        return $lines ?: $this->paidLinesFromBook($payout);
    }

    /**
     * The same for payouts from before we kept their lines: the book has them, right after the entry of the payer.
     *
     * @return list<array{to: string, cents: int}>
     */
    private function paidLinesFromBook(Payout $payout): array
    {
        // The database takes "payout p-77" and "payout P-77" for the same reason, so compare exactly here as well.
        $paid = "payout $payout->payout";
        $got = "payout $payout->payout from $payout->account";

        $start = Entry::where('account', $payout->account)->where('cents', -$payout->cents)->where('reason', $paid)
            ->orderBy('id')->get()->first(fn (Entry $entry) => $entry->reason === $paid);

        $lines = [];
        $sum = 0;
        if ($start) {
            foreach (Entry::where('id', '>', $start->id)->where('cents', '>', 0)->where('reason', $got)->orderBy('id')->get() as $entry) {
                if ($entry->reason === $got && $sum < $payout->cents) {
                    $lines[] = ['to' => $entry->account, 'cents' => $entry->cents];
                    $sum += $entry->cents;
                }
            }
        }
        // Never guess with money: the lines have to add up to what was paid.
        if ($sum !== $payout->cents) {
            throw new Refused(409, 'The book does not show who got this payout');
        }

        return $lines;
    }

    /**
     * The checked list, or 400.
     *
     * @return list<array{to: string, cents: int}>
     */
    private function lines(Request $request): array
    {
        $lines = $request->json('lines');
        if (! is_array($lines) || $lines === [] || ! array_is_list($lines)) {
            throw new Refused(400, 'lines is missing or empty');
        }

        return array_map(fn (int $i) => [
            'to' => $this->text($request, "lines.$i.to"),
            'cents' => $this->positive($request, "lines.$i.cents", 'An amount in the list is not a positive whole number'),
        ], array_keys($lines));
    }
}
