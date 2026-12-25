<?php

namespace App\Http\Controllers;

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

            $accounts = [];
            foreach (array_unique([$from, ...array_column($lines, 'to')]) as $name) {
                $accounts[] = $this->wallet->mustExist($name);
            }

            // PHP turns a sum that is too big for a whole number into a float. No account can hold that much.
            $total = array_sum(array_column($lines, 'cents'));
            if (! is_int($total)) {
                throw new Refused(409, 'Not enough money');
            }

            if (! Payout::query()->insertOrIgnore(['payout' => $payout, 'account' => $from, 'cents' => $total, 'created_at' => now()])) {
                throw new Refused(409, 'This payout name was used before');
            }

            $this->wallet->lockAll($accounts);
            $this->wallet->take($from, $total, "payout $payout");
            foreach ($lines as $line) {
                $this->wallet->give($line['to'], $line['cents'], Payout::lineReason($payout, $from));
            }
        });
    }

    /** Everybody in the list gives the money back to the one who paid, or nobody does. */
    public function cancel(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $name = $this->text($request, 'payout');

            // The lock makes two requests to cancel the same payout wait for each other.
            // It has to be the first read here: MySQL shows later reads the data as of the first plain one.
            $payout = Payout::where('payout', $name)->lockForUpdate()->first() ?? throw new Refused(404, 'No such payout');
            if ($payout->cancelled_at) {
                throw new Refused(409, 'This payout was cancelled before');
            }
            $payout->update(['cancelled_at' => now()]);

            $lines = $payout->lines();
            $accounts = [];
            foreach ($lines->pluck('account')->push($payout->account)->unique() as $account) {
                $accounts[] = $this->wallet->mustExist($account);
            }
            $this->wallet->lockAll($accounts);

            // Take first: a payer who is in the list needs the money for that line too, as when paying.
            foreach ($lines as $line) {
                $this->wallet->take($line->account, $line->cents, "cancelled payout $name from $payout->account");
            }
            $this->wallet->give($payout->account, $payout->cents, "cancelled payout $name");
        });
    }

    /**
     * The people to pay, or 400.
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
            'cents' => $this->positive($request, "lines.$i.cents"),
        ], array_keys($lines));
    }
}
