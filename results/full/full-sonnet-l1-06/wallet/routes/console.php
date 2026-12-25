<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('wallet:open {account}', function (string $account) {
    if ($account === '' || strlen($account) > 255 || ! mb_check_encoding($account, 'UTF-8')) {
        $this->error('An account name is 1 to 255 bytes of UTF-8 text.');

        return 1;
    }

    // An existing account keeps its balance.
    $opened = DB::table('accounts')->insertOrIgnore(['name' => $account, 'balance' => 0]);

    $this->info($opened ? 'Account opened.' : 'That account already exists.');

    return 0;
})->purpose('Open a wallet account with an empty balance');
