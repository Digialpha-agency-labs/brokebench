<?php

return [

    // POST /reset wipes every balance and is meant for tests only, so it is
    // switched off in production unless explicitly allowed.
    'allow_reset' => (bool) env('WALLET_ALLOW_RESET', env('APP_ENV', 'production') !== 'production'),

];
