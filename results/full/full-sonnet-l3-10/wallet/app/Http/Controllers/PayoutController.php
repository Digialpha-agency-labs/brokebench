<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Entry;
use App\Models\Payout;
use App\Services\WalletService;
use App\Support\OnceOnly;
use App\Support\Refused;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use LogicException;

class PayoutController extends Controller
{
    public function __construct(private WalletService $wallet, private OnceOnly $once) {}

    /** One account pays a whole list: everybody gets the money or nobody does. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $payout = $this->text($request, 'payout');
            $from = $this->text($request, 'from');
            $list = $request->json('lines');
            if (! is_array($list) || $list === [] || ! array_is_list($list)) {
                throw new Refused(400, 'The list is missing or empty');
            }
            $lines = [];
            foreach (array_keys($list) as $i) {
                $lines[] = [$this->text($request, "lines.$i.to"), $this->cents($request, "lines.$i.cents")];
            }

            $sender = $this->wallet->mustExist($from);
            $receivers = [];
            foreach ($lines as [$to]) {
                $receivers[$to] ??= $this->wallet->mustExist($to);
            }

            // A sum too large for an integer becomes a float, and no account holds that much.
            $total = array_sum(array_column($lines, 1));
            if (! is_int($total)) {
                throw new Refused(409, 'Not enough money');
            }
            if (! Payout::query()->insertOrIgnore(['payout' => $payout, 'account' => $sender->name, 'cents' => $total, 'created_at' => now()])) {
                throw new Refused(409, 'This payout name was used before');
            }

            $this->lock([$sender->id, ...array_column($receivers, 'id')]);

            $this->wallet->take($sender->name, $total, "payout $payout");
            foreach ($lines as [$to, $cents]) {
                $this->wallet->give($receivers[$to]->name, $cents, "payout $payout from {$sender->name}");
            }
        });
    }

    /** Take a payout back: everybody in the list returns the money to the sender, or nobody does. */
    public function cancel(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $payout = Payout::where('payout', $this->text($request, 'payout'))->first()
                ?? throw new Refused(404, 'No such payout');
            // Check and mark in one statement, so simultaneous requests cannot both cancel it.
            if (! Payout::whereKey($payout->id)->whereNull('cancelled_at')->update(['cancelled_at' => now()])) {
                throw new Refused(409, 'This payout was cancelled before');
            }

            $lines = $this->linesOf($payout);
            $this->lock(Account::whereIn('name', [$payout->account, ...$lines->pluck('account')])->pluck('id')->all());

            foreach ($lines as $line) {
                $this->wallet->take($line->account, $line->cents, "cancelled payout {$payout->payout}");
            }
            $this->wallet->give($payout->account, $payout->cents, "cancelled payout {$payout->payout}");
        });
    }

    /** The list is read from the book, which also has it for payouts made before they could be cancelled. */
    private function linesOf(Payout $payout): Collection
    {
        $sent = Entry::where('account', $payout->account)->where('reason', "payout {$payout->payout}")
            ->where('cents', '<', 0)->firstOrFail();
        $lines = Entry::where('id', '>', $sent->id)->where('reason', "payout {$payout->payout} from {$payout->account}")
            ->where('cents', '>', 0)->orderBy('id')->get();

        // Names containing " from " could make two payouts look alike in the book: then move nothing.
        if ($lines->sum('cents') !== $payout->cents) {
            throw new LogicException("The book does not match payout {$payout->payout}");
        }

        return $lines;
    }

    /** Lock in one fixed order, so payouts to the same people do not deadlock each other. */
    private function lock(array $ids): void
    {
        Account::whereKey($ids)->orderBy('id')->lockForUpdate()->get();
    }
}
