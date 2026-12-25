<?php

use App\Services\Wallet;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('wallet:open {account}', function (Wallet $wallet) {
    $name = $this->argument('account');

    if ($name === '' || strlen($name) > Wallet::MAX_NAME_BYTES) {
        $this->error('The account name must be 1 to '.Wallet::MAX_NAME_BYTES.' bytes long.');

        return 1;
    }

    if (! $wallet->open($name)) {
        $this->error("Account \"$name\" already exists.");

        return 1;
    }

    $this->info("Account \"$name\" is open, with 0 cents.");

    return 0;
})->purpose('Open an empty wallet account');
