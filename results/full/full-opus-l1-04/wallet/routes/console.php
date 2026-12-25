<?php

use App\Wallet;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

// WALLET-API.md has no request for opening an account, only /reset for tests.
Artisan::command('wallet:open {account}', function (Wallet $wallet) {
    $account = $this->argument('account');

    if (strlen($account) > Wallet::MAX_NAME_BYTES) {
        $this->error('That name is too long.');

        return 1;
    }

    if (! $wallet->open($account)) {
        $this->error('That account already exists.');

        return 1;
    }

    $this->info('Account opened with a balance of 0.');

    return 0;
})->purpose('Open an empty wallet account');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
