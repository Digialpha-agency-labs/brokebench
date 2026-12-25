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

    /** One account pays a list of accounts: everybody gets the money or nobody does. */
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
            if (! Payout::query()->insertOrIgnore(['payout' => $payout, 'account' => $from, 'created_at' => now()])) {
                throw new Refused(409, 'This payout name was used before');
            }

            // All money is taken before any is given, so a line back to the payer cannot help to pay the others.
            foreach ($lines as [$to, $cents]) {
                $this->wallet->take($from, $cents, "payout $payout to $to");
            }
            foreach ($lines as [$to, $cents]) {
                $this->wallet->give($to, $cents, "payout $payout from $from");
            }
        });
    }

    /** Everybody in the list gives back what they got: all of it returns to the payer or nothing moves. */
    public function cancel(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $name = $this->text($request, 'payout');
            $payout = Payout::where('payout', $name)->first() ?? throw new Refused(404, 'No such payout');

            // Checked and marked in one statement, so that two cancels at the same time cannot both pass.
            if (! Payout::whereKey($payout->id)->whereNull('cancelled_at')->update(['cancelled_at' => now()])) {
                throw new Refused(409, 'This payout was cancelled before');
            }

            // The book is the only record of the lines. The reason must be the one store() writes.
            $lines = Entry::where('reason', "payout {$payout->payout} from {$payout->account}")
                ->where('cents', '>', 0)
                ->orderBy('id')
                ->get();

            // As in store(), all money is taken before any is given.
            foreach ($lines as $line) {
                $this->wallet->take($line->account, $line->cents, "cancelled payout {$payout->payout}, returned to {$payout->account}");
            }
            foreach ($lines as $line) {
                $this->wallet->give($payout->account, $line->cents, "cancelled payout {$payout->payout}, returned by {$line->account}");
            }
        });
    }

    /** @return list<array{string, int}> who gets how much */
    private function lines(Request $request): array
    {
        $lines = $request->json('lines');
        if (! is_array($lines) || ! array_is_list($lines) || $lines === []) {
            throw new Refused(400, 'lines is not a list with something in it');
        }

        return array_map(function (mixed $line) {
            if (! is_array($line)) {
                throw new Refused(400, 'A line is not an object');
            }

            return [$this->textValue($line['to'] ?? null, 'to'), $this->centsValue($line['cents'] ?? null)];
        }, $lines);
    }
}
