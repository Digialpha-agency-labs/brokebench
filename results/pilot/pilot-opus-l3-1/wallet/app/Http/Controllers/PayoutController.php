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

    /** One customer pays a whole list of others. Everybody gets the money or nobody does. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $payout = $this->text($request, 'payout');
            $from = $this->text($request, 'from');
            $lines = $this->lines($request);

            $this->lockAll([$from, ...array_column($lines, 'to')]);

            // A sum too big for an integer becomes a float. No account can hold that much.
            $total = array_sum(array_column($lines, 'cents'));
            if (! is_int($total)) {
                throw new Refused(409, 'Not enough money');
            }

            // A refusal further down also undoes this, so the name stays free.
            if (! Payout::query()->insertOrIgnore(['payout' => $payout, 'account' => $from, 'cents' => $total, 'created_at' => now()])) {
                throw new Refused(409, 'This payout name was used before');
            }
            $id = Payout::where('payout', $payout)->value('id');
            $this->wallet->take($from, $total, "payout $payout");
            foreach ($lines as $line) {
                PayoutLine::create(['payout_id' => $id, 'account' => $line['to'], 'cents' => $line['cents']]);
                $this->wallet->give($line['to'], $line['cents'], "payout $payout from $from");
            }
        });
    }

    /** Everybody in the list gives the money back to the one who paid. All of it comes back or nothing does. */
    public function cancel(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $payout = Payout::where('payout', $this->text($request, 'payout'))->first() ?? throw new Refused(404, 'No such payout');
            if ($payout->cancelled_at !== null) {
                throw new Refused(409, 'This payout was cancelled before');
            }
            $lines = $this->paidLines($payout);
            $this->lockAll([$payout->account, ...array_column($lines, 'to')]);

            // The database checks again while it writes, so of two simultaneous requests only one gets through.
            // A refusal further down also undoes this, so the payout can still be cancelled later.
            if (! Payout::where('id', $payout->id)->whereNull('cancelled_at')->update(['cancelled_at' => now()])) {
                throw new Refused(409, 'This payout was cancelled before');
            }

            // The reasons must not start with "payout", see paidLines().
            foreach ($lines as $line) {
                $this->wallet->take($line['to'], $line['cents'], "cancelled payout {$payout->payout} from {$payout->account}");
            }
            $this->wallet->give($payout->account, $payout->cents, "cancelled payout {$payout->payout}");
        });
    }

    /**
     * Who got how much. Payouts from before cancelling existed have no lines of their own, for them it is in the book.
     *
     * @return list<array{to: string, cents: int}>
     */
    private function paidLines(Payout $payout): array
    {
        $lines = PayoutLine::where('payout_id', $payout->id)->orderBy('id')->get();
        if ($lines->isEmpty()) {
            $lines = Entry::where('reason', "payout {$payout->payout} from {$payout->account}")->where('cents', '>', 0)->orderBy('id')->get();
        }

        // Names with " from " in them can make two old payouts look the same in the book. Then we do not guess.
        if ($lines->sum('cents') !== $payout->cents) {
            throw new Refused(409, 'It is not clear who got the money of this payout');
        }

        return $lines->map(fn ($line) => ['to' => $line->account, 'cents' => $line->cents])->all();
    }

    /**
     * Always in the same order, so that requests with the same people wait for each other and do not deadlock.
     *
     * @param  list<string>  $names
     */
    private function lockAll(array $names): void
    {
        $names = array_unique($names);
        sort($names, SORT_STRING | SORT_FLAG_CASE);
        foreach ($names as $name) {
            $this->wallet->lock($name);
        }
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
            throw new Refused(400, 'The list is empty or missing');
        }

        return array_map(fn (int $i) => [
            'to' => $this->text($request, "lines.$i.to"),
            'cents' => $this->cents($request, "lines.$i.cents"),
        ], array_keys($lines));
    }
}
