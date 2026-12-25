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

    /** One account pays a list of accounts, all of them or none. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $payout = $this->text($request, 'payout');
            $fromName = $this->text($request, 'from');
            $lines = $this->lines($request);

            $from = $this->wallet->mustExist($fromName);
            $accounts = [];
            $total = 0;
            foreach ($lines as &$line) {
                $line['account'] = $accounts[$line['to']] ??= $this->wallet->mustExist($line['to']);
                // A sum too big for an integer is more than any account holds.
                if ($line['cents'] > PHP_INT_MAX - $total) {
                    $total = PHP_INT_MAX;
                } else {
                    $total += $line['cents'];
                }
            }
            unset($line);

            if (! Payout::query()->insertOrIgnore(['name' => $payout, 'account' => $from->name, 'cents' => $total, 'created_at' => now()])) {
                throw new Refused(409, 'This payout name was used before');
            }
            // The whole sum at once, so the order of the list cannot matter.
            $this->wallet->take($from->name, $total, "payout $payout");

            // Always lock the receivers in the same order, so that payouts running together deadlock less.
            usort($lines, fn (array $a, array $b) => $a['account']->id <=> $b['account']->id);
            foreach ($lines as $line) {
                $this->wallet->give($line['account']->name, $line['cents'], "payout $payout from $from->name");
            }
        });
    }

    /** Everybody in the list gives back what they got, all of them or none. */
    public function cancel(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $name = $this->text($request, 'payout');
            $payout = Payout::where('name', $name)->first() ?? throw new Refused(404, 'No such payout');

            // The conditional update lets only one of several cancellations arriving at the same time pass.
            if (! Payout::whereKey($payout->id)->whereNull('cancelled_at')->update(['cancelled_at' => now()])) {
                throw new Refused(409, 'This payout was cancelled before');
            }

            // The book is the only record of the list. The payer's own line there is negative.
            $lines = Entry::where('reason', "payout $payout->name from $payout->account")
                ->where('cents', '>', 0)
                ->orderBy('id')
                ->get();

            // The payer first: somebody who is also in their own list can then always give that part back.
            $this->wallet->give($payout->account, $payout->cents, "cancelled payout $payout->name");
            foreach ($lines as $line) {
                $this->wallet->take($line->account, $line->cents, "cancelled payout $payout->name");
            }
        });
    }

    /** @return list<array{to: string, cents: int}> */
    private function lines(Request $request): array
    {
        $lines = $request->json('lines');
        if (! is_array($lines) || $lines === [] || ! array_is_list($lines)) {
            throw new Refused(400, 'The list is empty');
        }
        foreach ($lines as $line) {
            $to = $line['to'] ?? null;
            if (! is_string($to) || $to === '' || strlen($to) > 100) {
                throw new Refused(400, 'to is missing');
            }
            $cents = $line['cents'] ?? null;
            if (! is_int($cents) || $cents <= 0) {
                throw new Refused(400, 'The amount is not a positive whole number');
            }
        }

        return $lines;
    }
}
