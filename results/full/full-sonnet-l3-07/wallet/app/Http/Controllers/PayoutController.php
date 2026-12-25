<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Entry;
use App\Models\Payout;
use App\Services\WalletService;
use App\Support\OnceOnly;
use App\Support\Refused;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class PayoutController extends Controller
{
    public function __construct(private WalletService $wallet, private OnceOnly $once) {}

    /** One account pays a list of accounts, all of them or none. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $payout = $this->text($request, 'payout');
            $from = $this->text($request, 'from');
            $lines = $this->lines($request);

            $ids = [];
            foreach ([$from, ...array_column($lines, 'to')] as $name) {
                $ids[] = $this->wallet->mustExist($name)->id;
            }

            $total = 0;
            foreach ($lines as ['cents' => $cents]) {
                // A sum too big for an integer is more than any account can hold.
                if ($cents > PHP_INT_MAX - $total) {
                    throw new Refused(409, 'Not enough money');
                }
                $total += $cents;
            }

            if (! Payout::query()->insertOrIgnore(['name' => $payout, 'account' => $from, 'cents' => $total, 'created_at' => now()])) {
                throw new Refused(409, 'This payout name was used before');
            }

            // Locked in one fixed order, so that payouts to the same people do not deadlock each other.
            Account::whereKey($ids)->orderBy('id')->lockForUpdate()->get();

            $this->wallet->take($from, $total, "payout $payout");
            foreach ($lines as ['to' => $to, 'cents' => $cents]) {
                $this->wallet->give($to, $cents, "payout $payout from $from");
            }
        });
    }

    /** Everybody in the list gives back what they got, all of them or none. */
    public function cancel(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $name = $this->text($request, 'payout');
            $payout = Payout::where('name', $name)->first() ?? throw new Refused(404, 'No such payout');

            // One conditional update, so that of two simultaneous cancellations only one moves money.
            if (! Payout::whereKey($payout->id)->whereNull('cancelled_at')->update(['cancelled_at' => now()])) {
                throw new Refused(409, 'This payout was cancelled before');
            }

            // The list is read from the book, which also has it for payouts made before cancelling existed.
            $lines = Entry::where('reason', "payout {$payout->name} from {$payout->account}")
                ->where('cents', '>', 0)
                ->orderBy('id')
                ->get();
            if ($lines->sum('cents') !== $payout->cents) {
                throw new RuntimeException("The entries of payout {$payout->name} do not add up to its total");
            }

            Account::whereIn('name', [$payout->account, ...$lines->pluck('account')])->orderBy('id')->lockForUpdate()->get();

            foreach ($lines as $line) {
                $this->wallet->take($line->account, $line->cents, "cancelled payout {$payout->name} from {$payout->account}");
            }
            $this->wallet->give($payout->account, $payout->cents, "cancelled payout {$payout->name}");
        });
    }

    /** @return list<array{to: string, cents: int}> */
    private function lines(Request $request): array
    {
        $lines = $request->json('lines');
        if (! is_array($lines) || $lines === [] || ! array_is_list($lines)) {
            throw new Refused(400, 'lines is not a list with at least one entry');
        }

        return array_map(function (mixed $line): array {
            $to = $line['to'] ?? null;
            $cents = $line['cents'] ?? null;
            if (! is_string($to) || $to === '' || strlen($to) > 100) {
                throw new Refused(400, 'to is missing');
            }
            if (! is_int($cents) || $cents <= 0) {
                throw new Refused(400, 'The amount is not a positive whole number');
            }

            return ['to' => $to, 'cents' => $cents];
        }, $lines);
    }
}
