<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('wallet:open {account}', function (string $account) {
    // Checked here because "insert or ignore" would silently cut a long name short.
    if ($account === '' || strlen($account) > 255) {
        $this->error('An account name must be 1 to 255 bytes long.');

        return 1;
    }

    $opened = DB::table('accounts')->insertOrIgnore(['name' => $account, 'balance' => 0]);

    $this->info($opened ? 'Account opened with a balance of 0.' : 'This account already exists.');
})->purpose('Open an empty wallet account');
