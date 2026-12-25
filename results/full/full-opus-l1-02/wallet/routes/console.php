<?php

use App\Wallet;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

// WALLET-API.md has no request for opening an account outside of tests.
Artisan::command('wallet:open {name}', function (Wallet $wallet) {
    $name = $this->argument('name');

    if ($name === '' || strlen($name) > Wallet::MAX_NAME_LENGTH || ! mb_check_encoding($name, 'UTF-8')) {
        $this->error('This account name is not valid.');

        return 1;
    }

    if (! $wallet->open($name)) {
        $this->error('This account already exists.');

        return 1;
    }

    $this->info('Account opened with a balance of 0.');

    return 0;
})->purpose('Open an empty wallet account');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
