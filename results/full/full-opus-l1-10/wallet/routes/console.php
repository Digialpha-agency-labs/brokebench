<?php

use App\Services\Wallet;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('wallet:open {account}', function (Wallet $wallet) {
    $name = $this->argument('account');

    if (! $wallet->open($name)) {
        $this->error("Account \"{$name}\" already exists.");

        return 1;
    }

    $this->info("Account \"{$name}\" is open, with a balance of 0.");

    return 0;
})->purpose('Open an empty wallet account');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
