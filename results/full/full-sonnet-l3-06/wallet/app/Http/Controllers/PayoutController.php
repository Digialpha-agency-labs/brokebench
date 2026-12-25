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

            $this->lockAll([$from, ...array_column($lines, 0)]);
            if (! Payout::query()->insertOrIgnore(['name' => $payout, 'account' => $from, 'created_at' => now()])) {
                throw new Refused(409, 'This payout name was used before');
            }

            // All money is taken before any is given, so a payer in their own list cannot spend it twice.
            foreach ($lines as [$to, $cents]) {
                $this->wallet->take($from, $cents, "payout $payout to $to");
            }
            foreach ($lines as [$to, $cents]) {
                $this->wallet->give($to, $cents, "payout $payout from $from");
            }
        });
    }

    /** Everybody in the list gives back to the one who paid, everybody or nobody. */
    public function cancel(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $payout = Payout::where('name', $this->text($request, 'payout'))->first() ?? throw new Refused(404, 'No such payout');
            $from = $payout->account;

            // The book is the only record of the lines, also for payouts made before cancelling existed.
            $lines = Entry::where('reason', "payout {$payout->name} from $from")->where('cents', '>', 0)->orderBy('id')->get();

            $this->lockAll([$from, ...$lines->pluck('account')]);
            if (! Payout::whereKey($payout->id)->whereNull('cancelled_at')->update(['cancelled_at' => now()])) {
                throw new Refused(409, 'This payout is cancelled already');
            }

            // As in store(), all money is taken before any is given.
            foreach ($lines as $line) {
                $this->wallet->take($line->account, $line->cents, "cancelled payout {$payout->name}, back to $from");
            }
            foreach ($lines as $line) {
                $this->wallet->give($from, $line->cents, "cancelled payout {$payout->name}, back from {$line->account}");
            }
        });
    }

    /** Locks in one fixed order, so that payouts sharing accounts wait for each other and do not deadlock. */
    private function lockAll(array $names): void
    {
        $ids = [];
        foreach (array_unique($names) as $name) {
            $ids[$name] = $this->wallet->mustExist($name)->id;
        }
        asort($ids);
        foreach (array_keys($ids) as $name) {
            $this->wallet->lock((string) $name);
        }
    }
}
