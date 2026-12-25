<?php

namespace App\Http\Controllers;

use App\Support\Refused;
use Illuminate\Http\Request;

abstract class Controller
{
    /** A positive whole number of cents, or 400. */
    protected function cents(Request $request): int
    {
        $cents = $request->json('cents');
        if (! is_int($cents) || $cents <= 0) {
            throw new Refused(400, 'The amount is not a positive whole number');
        }

        return $cents;
    }

    protected function text(Request $request, string $field): string
    {
        $value = $request->json($field);
        if (! $this->isText($value)) {
            throw new Refused(400, "$field is missing");
        }

        return $value;
    }

    /** A list with at least one name, each once, or 400. */
    protected function names(Request $request, string $field): array
    {
        $values = $request->json($field);
        if (! is_array($values) || $values === [] || ! array_is_list($values) || ! array_all($values, $this->isText(...))) {
            throw new Refused(400, "$field is missing");
        }

        return array_values(array_unique($values));
    }

    private function isText(mixed $value): bool
    {
        return is_string($value) && $value !== '' && strlen($value) <= 100;
    }
}
