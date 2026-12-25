<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('wallet:open {name}', function (string $name) {
    if (strlen($name) > 255) {
        $this->error('The name is too long.');

        return 1;
    }

    $opened = DB::table('wallet_accounts')->insertOrIgnore(['name' => $name, 'balance' => 0]);

    $this->info($opened ? 'Account opened with 0 cents.' : 'This account already exists.');
})->purpose('Open an empty wallet account');
