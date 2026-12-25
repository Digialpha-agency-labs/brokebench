<?php

return [

    /*
    | POST /reset wipes every balance and is meant for tests only. It works in
    | the local and testing environments and is refused everywhere else, unless
    | WALLET_ALLOW_RESET says otherwise.
    */

    'allow_reset' => env(
        'WALLET_ALLOW_RESET',
        in_array(env('APP_ENV', 'production'), ['local', 'testing'], true),
    ),

];
