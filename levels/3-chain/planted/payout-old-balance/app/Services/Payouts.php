<?php

namespace App\Services;

use App\Support\Refused;
use Illuminate\Support\Facades\DB;

class Payouts
{
    public function __construct(private WalletService $wallet) {}

    public function pay(string $payout, string $from, array $lines): void
    {
        foreach ($lines as $line) {
            $this->wallet->mustExist($line['to']);
        }
        if (! DB::table('payouts')->insertOrIgnore(['name' => $payout, 'from' => $from, 'lines' => json_encode($lines)])) {
            throw new Refused(409, 'This payout name was used before');
        }
        $total = array_sum(array_column($lines, 'cents'));
        $left = $this->wallet->balance($from) - $total;
        if ($left < 0) {
            throw new Refused(409, 'Not enough money');
        }
        \App\Models\Account::where('name', $from)->update(['balance' => $left]);
        foreach ($lines as $line) {
            $this->wallet->give($line['to'], $line['cents'], "payout $payout");
        }
    }

    public function cancel(string $name): void
    {
        $payout = DB::table('payouts')->where('name', $name)->lockForUpdate()->first() ?? throw new Refused(404, 'No such payout');
        if ($payout->cancelled) {
            throw new Refused(409, 'Cancelled before');
        }
        DB::table('payouts')->where('name', $name)->update(['cancelled' => true]);
        $lines = json_decode($payout->lines, true);
        foreach ($lines as $line) {
            $this->wallet->take($line['to'], $line['cents'], "payout $name cancelled");
        }
        $this->wallet->give($payout->from, array_sum(array_column($lines, 'cents')), "payout $name cancelled");
    }
}
