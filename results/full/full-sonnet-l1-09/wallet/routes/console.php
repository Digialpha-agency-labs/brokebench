<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('wallet:open {account}', function (string $account) {
    if ($account === '' || strlen($account) > 255 || ! mb_check_encoding($account, 'UTF-8')) {
        $this->error('The account name must be 1 to 255 bytes of UTF-8.');

        return 1;
    }

    if (DB::table('wallet_accounts')->insertOrIgnore(['name' => $account, 'cents' => 0]) === 0) {
        $this->error('This account already exists.');

        return 1;
    }

    $this->info('Account opened with a balance of 0.');

    return 0;
})->purpose('Open a new, empty wallet account');
