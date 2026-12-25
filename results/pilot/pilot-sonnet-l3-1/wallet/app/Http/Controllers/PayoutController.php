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

    /** One account pays a whole list of accounts, all of them or none. */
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
                $lines[] = [
                    'to' => $this->text($request, "lines.$i.to"),
                    'cents' => $this->cents($request, "lines.$i.cents"),
                ];
            }

            $this->wallet->mustExist($from);
            if (! Payout::query()->insertOrIgnore(['name' => $payout, 'account' => $from, 'created_at' => now()])) {
                throw new Refused(409, 'This payout name was used before');
            }
            $this->wallet->payOut($from, $lines, $payout);
        });
    }

    /** Everybody in the list gives the money back to the payer, all of them or none. */
    public function cancel(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $payout = Payout::where('name', $this->text($request, 'payout'))->first()
                ?? throw new Refused(404, 'No such payout');

            // The conditional update lets only one of two requests at the same time cancel.
            if (! Payout::whereKey($payout->id)->whereNull('cancelled_at')->update(['cancelled_at' => now()])) {
                throw new Refused(409, 'This payout was cancelled before');
            }
            $this->wallet->takeBack($payout);
        });
    }
}
