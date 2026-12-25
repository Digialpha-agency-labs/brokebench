<?php

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('wallet:open {account}', function (string $account) {
    try {
        DB::table('wallet_accounts')->insert(['name' => $account, 'balance' => 0]);
    } catch (UniqueConstraintViolationException) {
        $this->error("The account \"$account\" already exists.");

        return 1;
    }

    $this->info("The account \"$account\" is open, with a balance of 0.");

    return 0;
})->purpose('Open a wallet account with a balance of zero');
