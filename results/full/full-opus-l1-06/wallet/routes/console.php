<?php

use App\Wallet;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

// WALLET-API.md has no request to open an account, and /reset is for tests only.
Artisan::command('wallet:open {account}', function (Wallet $wallet) {
    $name = $this->argument('account');

    if ($name === '' || mb_strlen($name) > 255) {
        $this->error('An account name has 1 to 255 characters.');

        return 1;
    }

    if (! $wallet->open($name)) {
        $this->error("Account {$name} already exists.");

        return 1;
    }

    $this->info("Account {$name} is open, with a balance of 0.");

    return 0;
})->purpose('Open an empty wallet account');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
