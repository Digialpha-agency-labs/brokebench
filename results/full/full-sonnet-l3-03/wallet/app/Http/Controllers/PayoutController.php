<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Entry;
use App\Services\WalletService;
use App\Support\OnceOnly;
use App\Support\Refused;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PayoutController extends Controller
{
    public function __construct(private WalletService $wallet, private OnceOnly $once) {}

    /** One customer pays a whole list of others, everybody or nobody. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $payout = $this->text($request, 'payout');
            $from = $this->text($request, 'from');
            $lines = $this->lines($request);

            $sender = $this->wallet->mustExist($from);
            $receivers = array_map(fn (array $line) => $this->wallet->mustExist($line['to']), $lines);

            if (! DB::table('payouts')->insertOrIgnore(['payout' => $payout, 'account' => $sender->name, 'created_at' => now()])) {
                throw new Refused(409, 'This payout name was used before');
            }

            // Lock everybody in one fixed order, so payouts with the same people do not deadlock each other.
            $ids = array_unique([$sender->id, ...array_column($receivers, 'id')]);
            Account::whereKey($ids)->orderBy('id')->lockForUpdate()->get();

            $total = array_sum(array_column($lines, 'cents'));
            // A sum too big for an integer becomes a float, and is more than any account holds.
            if (! is_int($total)) {
                throw new Refused(409, 'Not enough money');
            }
            // The whole sum leaves first, so money the sender pays to themselves does not count towards it.
            $this->wallet->take($sender->name, $total, "payout $payout");
            foreach ($lines as $i => $line) {
                $this->wallet->give($receivers[$i]->name, $line['cents'], "payout $payout from {$sender->name}");
            }
        });
    }

    /** Take a payout back: everybody returns what they got, all of it or nothing. */
    public function cancel(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $name = $this->text($request, 'payout');

            // This lock must come before any plain read, so a second cancel waits and the book below is up to date.
            $payout = DB::table('payouts')->where('payout', $name)->lockForUpdate()->first()
                ?? throw new Refused(404, 'No such payout');
            if ($payout->cancelled_at !== null) {
                throw new Refused(409, 'This payout was cancelled before');
            }
            DB::table('payouts')->where('id', $payout->id)->update(['cancelled_at' => now()]);

            // The lines are read from the book, which also has them for payouts made before cancelling existed.
            $paid = Entry::where('account', $payout->account)
                ->where('reason', "payout {$payout->payout}")
                ->where('cents', '<', 0)
                ->sole();
            $received = Entry::where('id', '>', $paid->id)
                ->where('reason', "payout {$payout->payout} from {$payout->account}")
                ->where('cents', '>', 0)
                ->orderBy('id')
                ->get();

            $ids = Account::whereIn('name', [$payout->account, ...$received->pluck('account')])->pluck('id');
            Account::whereKey($ids)->orderBy('id')->lockForUpdate()->get();

            // Everything is taken back first, so a sender who is in the list must still have that share too.
            foreach ($received as $line) {
                $this->wallet->take($line->account, $line->cents, "cancel payout {$payout->payout}");
            }
            $this->wallet->give($payout->account, -$paid->cents, "cancel payout {$payout->payout}");
        });
    }

    /**
     * A list that is not empty, each line with a receiver and a positive whole number of cents, or 400.
     *
     * @return list<array{to: string, cents: int}>
     */
    private function lines(Request $request): array
    {
        $lines = $request->json('lines');
        if (! is_array($lines) || $lines === [] || ! array_is_list($lines)) {
            throw new Refused(400, 'The list is empty or missing');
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
