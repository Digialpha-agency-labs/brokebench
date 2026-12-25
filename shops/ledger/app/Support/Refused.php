<?php

namespace App\Support;

use Exception;
use Illuminate\Http\JsonResponse;

/** Throw this to say no. Everything the request has done so far is undone and the customer gets the status. */
class Refused extends Exception
{
    public function __construct(public readonly int $status, string $why = '')
    {
        parent::__construct($why);
    }

    public function render(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => $this->getMessage()], $this->status);
    }
}
