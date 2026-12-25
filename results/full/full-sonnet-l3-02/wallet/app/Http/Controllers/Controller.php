<?php

namespace App\Http\Controllers;

use App\Support\Refused;
use Illuminate\Http\Request;

abstract class Controller
{
    /** A positive whole number of cents, or 400. */
    protected function cents(Request $request): int
    {
        return $this->centsValue($request->json('cents'));
    }

    protected function centsValue(mixed $cents): int
    {
        if (! is_int($cents) || $cents <= 0) {
            throw new Refused(400, 'The amount is not a positive whole number');
        }

        return $cents;
    }

    protected function text(Request $request, string $field): string
    {
        return $this->textValue($request->json($field), $field);
    }

    protected function textValue(mixed $value, string $field): string
    {
        if (! is_string($value) || $value === '' || strlen($value) > 100) {
            throw new Refused(400, "$field is missing");
        }

        return $value;
    }
}
