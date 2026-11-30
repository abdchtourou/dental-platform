<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A password must not be the account's email address (compared case-insensitively). */
class NotSameAsEmail implements ValidationRule
{
    public function __construct(private ?string $email) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->email !== null && is_string($value) && mb_strtolower(trim($value)) === mb_strtolower(trim($this->email))) {
            $fail('validation.password_is_email')->translate();
        }
    }
}
