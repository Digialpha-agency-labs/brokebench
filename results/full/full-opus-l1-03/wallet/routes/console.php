<?php

use App\Services\Wallet;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('wallet:open {account}', function (Wallet $wallet) {
    $name = (string) $this->argument('account');

    if ($name === '' || mb_strlen($name) > Wallet::MAX_NAME_LENGTH) {
        $this->error('An account name has 1 to '.Wallet::MAX_NAME_LENGTH.' characters.');

        return 1;
    }

    if (! $wallet->open($name)) {
        $this->error("The account \"$name\" already exists.");

        return 1;
    }

    $this->info("The account \"$name\" is open, with a balance of 0.");

    return 0;
})->purpose('Open an empty wallet account');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
