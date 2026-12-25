<?php

namespace App\Http\Controllers;

use App\Models\Account;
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
            $fromName = $this->text($request, 'from');
            $lines = $this->lines($request);

            // The names as stored: the database also finds "ali" when asked for "Ali".
            $from = $this->wallet->mustExist($fromName);
            $people = [];
            foreach ($lines as $line) {
                $people[$line['to']] ??= $this->wallet->mustExist($line['to']);
            }

            $this->lockAll([$from, ...array_values($people)]);

            // A sum too big for an integer becomes a float. Nobody has that much money.
            $total = array_sum(array_column($lines, 'cents'));
            if (! is_int($total)) {
                throw new Refused(409, 'Not enough money');
            }
            // A refusal after this also forgets the name again.
            if (! Payout::query()->insertOrIgnore(['payout' => $payout, 'account' => $from->name, 'cents' => $total, 'created_at' => now()])) {
                throw new Refused(409, 'This payout name was used before');
            }

            $id = Payout::where('payout', $payout)->value('id');

            $this->wallet->take($from->name, $total, "payout $payout");
            foreach ($lines as $line) {
                $to = $people[$line['to']]->name;
                PayoutLine::create(['payout_id' => $id, 'account' => $to, 'cents' => $line['cents']]);
                $this->wallet->give($to, $line['cents'], "payout $payout from $from->name");
            }
        });
    }

    /** Take a payout back. Everybody returns what they got or nobody does. */
    public function cancel(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $payout = Payout::where('payout', $this->text($request, 'payout'))->first() ?? throw new Refused(404, 'No such payout');
            $lines = PayoutLine::where('payout_id', $payout->id)->orderBy('id')->get();

            // Accounts before the payout, the same order as in store().
            $names = $lines->pluck('account')->push($payout->account)->uniqueStrict();
            $this->lockAll($names->map(fn (string $name) => $this->wallet->mustExist($name))->all());

            // Checked in the update itself, because $payout may be out of date by now. A refusal after this also undoes it.
            if (! Payout::where('id', $payout->id)->whereNull('cancelled_at')->update(['cancelled_at' => now()])) {
                throw new Refused(409, 'This payout was cancelled before');
            }
            // The lines of old payouts were copied from the book. Never move money when they are not complete.
            if ($lines->sum('cents') !== $payout->cents) {
                throw new Refused(409, 'We do not know for sure who got the money of this payout');
            }

            foreach ($lines as $line) {
                $this->wallet->take($line->account, $line->cents, "cancelled payout $payout->payout from $payout->account");
            }
            $this->wallet->give($payout->account, $payout->cents, "cancelled payout $payout->payout");
        });
    }

    /**
     * Lock everybody first and always in the same order, so simultaneous payouts and cancellations queue up here instead of deadlocking.
     *
     * @param  array<Account>  $accounts
     */
    private function lockAll(array $accounts): void
    {
        $names = array_column($accounts, 'name', 'id');
        ksort($names);
        foreach ($names as $name) {
            $this->wallet->lock($name);
        }
    }

    /**
     * The list of the request, or 400 when it is empty or something in it is wrong.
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
            'cents' => $this->cents($request, "lines.$i.cents"),
        ], array_keys($lines));
    }
}
