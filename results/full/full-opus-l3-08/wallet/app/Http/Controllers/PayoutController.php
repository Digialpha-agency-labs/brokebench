<?php

namespace App\Http\Controllers;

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

    /** One account pays everybody in a list, or nobody. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $payout = $this->text($request, 'payout');
            $from = $this->text($request, 'from');
            $lines = $this->lines($request);

            $this->wallet->lockAll([$from, ...array_column($lines, 'to')]);

            // PHP turns a sum that is too big for an integer into a float. No account can hold that much.
            $total = array_sum(array_column($lines, 'cents'));
            if (! is_int($total)) {
                throw new Refused(409, 'Not enough money');
            }
            if (! Payout::query()->insertOrIgnore(['name' => $payout, 'account' => $from, 'cents' => $total, 'lines' => json_encode($lines), 'created_at' => now()])) {
                throw new Refused(409, 'This payout name was used before');
            }

            $this->wallet->take($from, $total, "payout $payout");
            foreach ($lines as $line) {
                $this->wallet->give($line['to'], $line['cents'], "payout $payout from $from");
            }
        });
    }

    /** Everybody in the list gives the money back to the one who paid, or nobody does. */
    public function cancel(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $name = $this->text($request, 'payout');
            $payout = Payout::where('name', $name)->first() ?? throw new Refused(404, 'No such payout');
            $lines = $payout->lines ?? $this->linesFromTheBook($payout);

            // First the accounts and then the payout, the same order as in store().
            $this->wallet->lockAll([$payout->account, ...array_column($lines, 'to')]);

            // Checked and marked in one statement, so simultaneous requests cannot cancel twice.
            // If somebody has not enough money below, this is undone.
            if (! Payout::whereKey($payout->id)->whereNull('cancelled_at')->update(['cancelled_at' => now()])) {
                throw new Refused(409, 'This payout was cancelled before');
            }

            // The payer comes first: a payer who is also in the list gives that part back out of the returned money.
            $this->wallet->give($payout->account, $payout->cents, "cancelled payout $payout->name");
            foreach ($lines as $line) {
                $this->wallet->take($line['to'], $line['cents'], "cancelled payout $payout->name from $payout->account");
            }
        });
    }

    /**
     * Payouts from before we could cancel did not keep their list, but every line is in the book, after the entry of
     * the payer. Different names can give the same reason ("payout A from B from C"), so stop when the total is reached.
     *
     * @return list<array{to: string, cents: int}>
     */
    private function linesFromTheBook(Payout $payout): array
    {
        $paid = (int) Entry::where('account', $payout->account)
            ->where('reason', "payout $payout->name")
            ->where('cents', -$payout->cents)
            ->value('id');
        $entries = Entry::where('id', '>', $paid)
            ->where('reason', "payout $payout->name from $payout->account")
            ->where('cents', '>', 0)
            ->orderBy('id')
            ->get();

        $lines = [];
        $left = $payout->cents;
        foreach ($entries as $entry) {
            if ($left <= 0) {
                break;
            }
            $lines[] = ['to' => $entry->account, 'cents' => $entry->cents];
            $left -= $entry->cents;
        }
        if ($left !== 0) {
            throw new Refused(409, 'The book does not show who got this payout');
        }

        return $lines;
    }

    /** @return list<array{to: string, cents: int}> */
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
