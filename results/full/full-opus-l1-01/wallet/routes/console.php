<?php

use App\Wallet\Wallet;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

// The HTTP API has no way to open an account, apart from the test-only /reset.
Artisan::command('wallet:open {account}', function (Wallet $wallet) {
    $name = (string) $this->argument('account');

    if (! Wallet::isValidName($name)) {
        $this->error('An account name must have 1 to '.Wallet::MAX_NAME_LENGTH.' characters.');

        return 1;
    }

    if (! $wallet->open($name)) {
        $this->error("Account {$name} already exists. Nothing changed.");

        return 1;
    }

    $this->info("Account {$name} is open with a balance of 0.");

    return 0;
})->purpose('Open an empty wallet account');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
