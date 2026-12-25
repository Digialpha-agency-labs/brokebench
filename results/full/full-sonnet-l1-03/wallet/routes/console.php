<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('wallet:open {account}', function (string $account) {
    if ($account === '' || strlen($account) > 255) {
        $this->error('An account name must be 1 to 255 bytes long.');

        return 1;
    }

    $opened = DB::table('wallet_accounts')->insertOrIgnore(['id' => $account, 'balance' => 0]);

    $this->info($opened ? 'Account opened with 0 cents.' : 'That account already exists.');

    return 0;
})->purpose('Open an empty wallet account');
