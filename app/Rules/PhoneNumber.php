<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class PhoneNumber implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (! is_string($value) && ! is_numeric($value)) {
            $fail("The {$attribute} must contain only digits and at most 10 numbers.");

            return;
        }

        if (preg_match('/^\d{1,10}$/', (string) $value) !== 1) {
            $fail("The {$attribute} must contain only digits and at most 10 numbers.");
        }
    }
}
