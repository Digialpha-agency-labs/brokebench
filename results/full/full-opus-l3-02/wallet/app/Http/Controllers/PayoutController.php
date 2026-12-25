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

    /** A customer pays a whole list of people. Everybody gets the money or nobody does. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $payout = $this->text($request, 'payout');
            $from = $this->text($request, 'from');
            $lines = $this->lines($request);

            $this->wallet->lockAll([$from, ...array_column($lines, 'to')]);

            $total = array_sum(array_column($lines, 'cents'));
            if (! is_int($total)) {
                // The sum is too big for a whole number in PHP, and so for any balance.
                throw new Refused(409, 'Not enough money');
            }
            if (! Payout::query()->insertOrIgnore(['payout' => $payout, 'account' => $from, 'cents' => $total, 'created_at' => now()])) {
                throw new Refused(409, 'This payout name was used before');
            }

            $id = Payout::where('payout', $payout)->value('id');

            $this->wallet->take($from, $total, "payout $payout");
            foreach ($lines as $line) {
                $this->wallet->give($line['to'], $line['cents'], "payout $payout from $from");
                PayoutLine::create(['payout_id' => $id, 'account' => $line['to'], 'cents' => $line['cents']]);
            }
        });
    }

    /** Take a payout back. Everybody in the list returns the money to the payer or nobody does. */
    public function cancel(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $name = $this->text($request, 'payout');
            $payout = Payout::where('payout', $name)->first() ?? throw new Refused(404, 'No such payout');
            $lines = PayoutLine::where('payout_id', $payout->id)->orderBy('id')->get();
            if ($lines->sum('cents') !== $payout->cents) {
                // Never take back only a part.
                throw new Refused(409, 'It is not known who got this payout');
            }

            // Accounts first and then the payout, the same order as when paying.
            $this->wallet->lockAll([$payout->account, ...$lines->pluck('account')->all()]);

            // Of several cancellations at the same time only one changes the row.
            if (! Payout::whereKey($payout->id)->whereNull('cancelled_at')->update(['cancelled_at' => now()])) {
                throw new Refused(409, 'This payout was cancelled before');
            }

            foreach ($lines as $line) {
                $this->wallet->take($line->account, $line->cents, "cancelled payout $payout->payout from $payout->account");
            }
            $this->wallet->give($payout->account, $payout->cents, "cancelled payout $payout->payout");
        });
    }

    /**
     * The list with at least one line, everything in it checked, or 400.
     *
     * @return list<array{to: string, cents: int}>
     */
    private function lines(Request $request): array
    {
        $lines = $request->json('lines');
        if (! is_array($lines) || $lines === [] || ! array_is_list($lines)) {
            throw new Refused(400, 'The list is missing or empty');
        }

        return array_map(function (mixed $line) {
            if (! is_array($line)) {
                throw new Refused(400, 'A line of the list is not complete');
            }

            return ['to' => $this->checkText($line['to'] ?? null, 'to'), 'cents' => $this->checkCents($line['cents'] ?? null)];
        }, $lines);
    }
}
