<?php

namespace App\Http\Controllers;

use App\Models\Entry;
use App\Models\Payout;
use App\Services\WalletService;
use App\Support\OnceOnly;
use App\Support\Refused;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use LogicException;

class PayoutController extends Controller
{
    public function __construct(private WalletService $wallet, private OnceOnly $once) {}

    /** One customer pays a whole list of others: everybody or nobody. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $payout = $this->text($request, 'payout');
            $from = $this->text($request, 'from');
            $lines = $this->lines($request);

            $this->wallet->mustExist($from);
            foreach ($lines as [$to]) {
                $this->wallet->mustExist($to);
            }

            // A sum too large for an integer becomes a float, and is more than any account holds.
            $total = array_sum(array_column($lines, 1));
            if (! is_int($total)) {
                throw new Refused(409, 'Not enough money');
            }
            if (! Payout::query()->insertOrIgnore(['name' => $payout, 'account' => $from, 'cents' => $total, 'created_at' => now()])) {
                throw new Refused(409, 'This payout name was used before');
            }

            // Taken in one piece first, so money the payer has in the list cannot help to cover it.
            $this->wallet->take($from, $total, "payout $payout");
            foreach ($lines as [$to, $cents]) {
                $this->wallet->give($to, $cents, "payout $payout from $from");
            }
        });
    }

    /** Take a payout back: everybody in the list returns their money, or nobody does. */
    public function cancel(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $name = $this->text($request, 'payout');
            $payout = Payout::where('name', $name)->first() ?? throw new Refused(404, 'No such payout');

            // Checked and marked in one statement, so simultaneous requests cannot both cancel.
            if (! Payout::whereKey($payout->id)->whereNull('cancelled_at')->update(['cancelled_at' => now()])) {
                throw new Refused(409, 'This payout was cancelled before');
            }

            // Everything is taken first, so the money going back to a payer in the list cannot help to cover it.
            foreach ($this->paidLines($payout) as [$to, $cents]) {
                $this->wallet->take($to, $cents, "cancelled payout {$payout->name}, back to {$payout->account}");
            }
            $this->wallet->give($payout->account, $payout->cents, "cancelled payout {$payout->name}");
        });
    }

    /**
     * Who got how much, read from the book: the payouts table only has the total.
     *
     * @return list<array{string, int}>
     */
    private function paidLines(Payout $payout): array
    {
        $taken = Entry::where('account', $payout->account)->where('reason', "payout {$payout->name}")->where('cents', '<', 0)->firstOrFail();
        $entries = Entry::where('id', '>', $taken->id)
            ->where('reason', "payout {$payout->name} from {$payout->account}")
            ->where('cents', '>', 0)
            ->orderBy('id')
            ->cursor();

        // Stop at the total: names containing " from " can give a later payout the same reason.
        $lines = [];
        $left = $payout->cents;
        foreach ($entries as $entry) {
            $lines[] = [$entry->account, $entry->cents];
            $left -= $entry->cents;
            if ($left <= 0) {
                break;
            }
        }
        if ($left !== 0) {
            throw new LogicException("The book does not add up for payout {$payout->name}");
        }

        return $lines;
    }

    /** @return list<array{string, int}> who gets how much, or 400. */
    private function lines(Request $request): array
    {
        $lines = $request->json('lines');
        if (! is_array($lines) || ! array_is_list($lines) || $lines === []) {
            throw new Refused(400, 'lines is missing');
        }

        return array_map(function (mixed $line): array {
            $to = $line['to'] ?? null;
            $cents = $line['cents'] ?? null;
            if (! is_string($to) || $to === '' || strlen($to) > 100) {
                throw new Refused(400, 'to is missing');
            }
            if (! is_int($cents) || $cents <= 0) {
                throw new Refused(400, 'The amount is not a positive whole number');
            }

            return [$to, $cents];
        }, $lines);
    }
}
