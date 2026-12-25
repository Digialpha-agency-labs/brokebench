<?php

use App\Services\Wallet;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

// The API has no request to create an account, so it is done here.
Artisan::command('wallet:open {name}', function (Wallet $wallet) {
    $name = $this->argument('name');

    if (! Wallet::isValidName($name)) {
        $this->error('This is not a usable account name.');

        return 1;
    }

    if (! $wallet->open($name)) {
        $this->error("Account {$name} already exists.");

        return 1;
    }

    $this->info("Account {$name} is open, with 0 cents.");

    return 0;
})->purpose('Open an empty wallet account');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
