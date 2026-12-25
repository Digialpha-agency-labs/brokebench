<?php

use App\Services\Wallet;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('wallet:open {account}', function (Wallet $wallet, string $account) {
    if (mb_strlen($account) > Wallet::MAX_NAME_LENGTH) {
        $this->error('The account name is too long.');

        return 1;
    }

    if (! $wallet->open($account)) {
        $this->error("The account [{$account}] already exists.");

        return 1;
    }

    $this->info("The account [{$account}] is open, with a balance of 0.");

    return 0;
})->purpose('Open an empty wallet account');
