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

    /** One account pays a whole list, everybody or nobody. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $payout = $this->text($request, 'payout');
            $from = $this->text($request, 'from');
            $list = $request->json('lines');
            if (! is_array($list) || $list === [] || ! array_is_list($list)) {
                throw new Refused(400, 'lines is missing');
            }
            $lines = [];
            foreach (array_keys($list) as $i) {
                $lines[] = [$this->text($request, "lines.$i.to"), $this->cents($request, "lines.$i.cents")];
            }

            $payer = $this->wallet->mustExist($from);
            $lines = array_map(fn (array $line) => [$this->wallet->mustExist($line[0]), $line[1]], $lines);
            // Everybody is paid in the same order, so that payouts to the same people do not deadlock each other.
            usort($lines, fn (array $a, array $b) => $a[0]->id <=> $b[0]->id);

            $record = json_encode(array_map(fn (array $line) => [$line[0]->name, $line[1]], $lines));
            if (! Payout::query()->insertOrIgnore(['name' => $payout, 'account' => $payer->name, 'lines' => $record, 'created_at' => now()])) {
                throw new Refused(409, 'This payout name was used before');
            }

            // All of it is taken before any is given, so a line back to the payer cannot fund a later one.
            foreach ($lines as [$to, $cents]) {
                $this->wallet->take($payer->name, $cents, "payout $payout to $to->name");
            }
            foreach ($lines as [$to, $cents]) {
                $this->wallet->give($to->name, $cents, "payout $payout from $payer->name");
            }
        });
    }

    /** Everybody in the list gives back what they got, all of it or nothing. */
    public function cancel(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            // The lock makes a second cancellation wait and then see that this one happened.
            $payout = Payout::where('name', $this->text($request, 'payout'))->lockForUpdate()->first()
                ?? throw new Refused(404, 'No such payout');
            if ($payout->cancelled_at) {
                throw new Refused(409, 'This payout was cancelled before');
            }

            $lines = $payout->lines ?? Entry::where('reason', "payout $payout->name from $payout->account")
                ->where('cents', '>', 0)
                ->orderBy('id')
                ->get()
                ->map(fn (Entry $entry) => [$entry->account, $entry->cents])
                ->all();

            // As in store(), all of it is taken before any is given.
            foreach ($lines as [$to, $cents]) {
                $this->wallet->take($to, $cents, "cancelled payout $payout->name from $payout->account");
            }
            foreach ($lines as [$to, $cents]) {
                $this->wallet->give($payout->account, $cents, "cancelled payout $payout->name to $to");
            }

            $payout->update(['cancelled_at' => now()]);
        });
    }
}
