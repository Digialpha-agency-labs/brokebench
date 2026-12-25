<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Payout;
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

            $accounts = [];
            foreach ([$from, ...array_column($lines, 'to')] as $name) {
                $accounts[$name] ??= $this->wallet->mustExist($name);
            }
            $this->wallet->lockAll($accounts);

            // Amounts too big to add up become a float. Nobody has that much money.
            $total = array_sum(array_column($lines, 'cents'));
            if (! is_int($total)) {
                throw new Refused(409, 'Not enough money');
            }

            // The names as we have them on file: the database accepts more than one spelling.
            $sender = $accounts[$from]->name;
            if (! Payout::query()->insertOrIgnore(['payout' => $payout, 'account' => $sender, 'cents' => $total, 'created_at' => now()])) {
                throw new Refused(409, 'This payout name was used before');
            }
            $this->wallet->take($sender, $total, Payout::paidReason($payout));
            foreach ($lines as $line) {
                $this->wallet->give($accounts[$line['to']]->name, $line['cents'], Payout::receivedReason($payout, $sender));
            }
        });
    }

    /** Take a payout back: everybody in the list returns the money to the payer, or nobody does. */
    public function cancel(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $name = $this->text($request, 'payout');
            $payout = Payout::where('payout', $name)->first() ?? throw new Refused(404, 'No such payout');
            $lines = $payout->lines();

            // Accounts first, then the payout: the same order as in store(), so the two do not block each other.
            $names = array_unique([$payout->account, ...array_column($lines, 'account')]);
            $this->wallet->lockAll(Account::whereIn('name', $names)->get()->all());

            // Only one of several simultaneous requests gets past this, whatever was read above.
            if (! Payout::whereKey($payout->id)->whereNull('cancelled_at')->update(['cancelled_at' => now()])) {
                throw new Refused(409, 'This payout was cancelled before');
            }

            // Everybody gives back before the payer gets anything, so a payer in the list needs the money too.
            foreach ($lines as $line) {
                $this->wallet->take($line->account, $line->cents, "cancelled payout {$payout->payout} from {$payout->account}");
            }
            $this->wallet->give($payout->account, $payout->cents, "cancelled payout {$payout->payout}");
        });
    }

    /**
     * Who gets how much, or 400.
     *
     * @return non-empty-list<array{to: string, cents: int}>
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
