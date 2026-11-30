<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Laravel's `boolean` rule accepts only true/false/1/0/"1"/"0", so `?success=true` (a query
 * string is always text) failed with 422. Call this before validating: "true"/"false",
 * "1"/"0", "yes"/"no", "on"/"off" (any case) become real booleans; anything else is left
 * as is, so the `boolean` rule still rejects it.
 */
final class BooleanInput
{
    public static function normalize(Request $request, string ...$keys): void
    {
        $merge = [];
        foreach ($keys as $key) {
            if (! $request->has($key)) {
                continue;
            }
            $value = $request->input($key);
            if (is_string($value)) {
                $bool = filter_var(trim($value), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($bool !== null && trim($value) !== '') {
                    $merge[$key] = $bool;
                }
            }
        }
        if ($merge) {
            $request->merge($merge);
        }
    }
}
