<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

Artisan::command('wallet:open {name}', function (string $name) {
    if ($name === '' || strlen($name) > 255) {
        $this->error('The name must be 1 to 255 bytes long.');

        return 1;
    }

    // An existing account is left as it is, balance included.
    $opened = DB::table('wallet_accounts')->insertOrIgnore(['name' => $name, 'balance' => 0]);

    $this->info($opened ? 'Account opened with a balance of 0.' : 'That account already exists.');

    return 0;
})->purpose('Open an empty wallet account');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
