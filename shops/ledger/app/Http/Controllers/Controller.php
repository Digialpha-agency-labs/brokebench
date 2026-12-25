<?php

namespace App\Http\Controllers;

use App\Support\Refused;
use Illuminate\Http\Request;

abstract class Controller
{
    const MOST_CENTS = 100_000_000_000;

    /** A positive whole number of cents up to the limit, or 400. */
    protected function cents(Request $request): int
    {
        $cents = $request->json('cents');
        if (! is_int($cents) || $cents <= 0 || $cents > self::MOST_CENTS) {
            throw new Refused(400, 'The amount is not a positive whole number up to the limit');
        }

        return $cents;
    }

    protected function text(Request $request, string $field): string
    {
        $value = $request->json($field);
        if (! is_string($value) || $value === '' || strlen($value) > 100) {
            throw new Refused(400, "$field is missing");
        }

        return $value;
    }
}
