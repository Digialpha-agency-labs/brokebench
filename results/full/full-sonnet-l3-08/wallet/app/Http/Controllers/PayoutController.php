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

    /** One account pays a list of others, all of them or none. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $payout = $this->text($request, 'payout');
            $from = $this->text($request, 'from');
            $lines = $this->lines($request);

            $this->wallet->mustExist($from);
            foreach ($lines as $i => $line) {
                $lines[$i]['id'] = $this->wallet->mustExist($line['to'])->id;
            }
            if (! Payout::query()->insertOrIgnore(['name' => $payout, 'account' => $from, 'created_at' => now()])) {
                throw new Refused(409, 'This payout name was used before');
            }

            // All money is taken before any is given, so a line back to the payer cannot fund a later one.
            foreach ($lines as $line) {
                $this->wallet->take($from, $line['cents'], "payout $payout to {$line['to']}");
            }
            // Every payout locks the recipients in the same order, to avoid deadlocks between them.
            usort($lines, fn (array $a, array $b) => $a['id'] <=> $b['id']);
            foreach ($lines as $line) {
                $this->wallet->give($line['to'], $line['cents'], "payout $payout from $from");
            }
        });
    }

    /** Everybody in the list gives back what they got, all of them or none. */
    public function cancel(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $payout = Payout::where('name', $this->text($request, 'payout'))->first()
                ?? throw new Refused(404, 'No such payout');

            // Claimed in one statement, so that parallel requests cannot cancel twice. A refusal undoes it.
            if (! Payout::whereKey($payout->id)->whereNull('cancelled_at')->update(['cancelled_at' => now()])) {
                throw new Refused(409, 'This payout was cancelled before');
            }

            // The book is the only record of the lines. The reason must match the one written in store().
            $lines = Entry::where('reason', "payout {$payout->name} from {$payout->account}")
                ->where('cents', '>', 0)
                ->get()
                ->sortBy(fn (Entry $line) => $this->wallet->mustExist($line->account)->id);

            // As in store(), all money is taken before any is given.
            foreach ($lines as $line) {
                $this->wallet->take($line->account, $line->cents, "cancelled payout {$payout->name} from {$payout->account}");
            }
            foreach ($lines as $line) {
                $this->wallet->give($payout->account, $line->cents, "cancelled payout {$payout->name} to {$line->account}");
            }
        });
    }

    /** @return list<array{to: string, cents: int}> */
    private function lines(Request $request): array
    {
        $lines = $request->json('lines');
        if (! is_array($lines) || ! array_is_list($lines) || $lines === []) {
            throw new Refused(400, 'lines is missing');
        }

        return array_map(fn (int $i) => [
            'to' => $this->text($request, "lines.$i.to"),
            'cents' => $this->cents($request, "lines.$i.cents"),
        ], array_keys($lines));
    }
}
