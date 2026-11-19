<?php

namespace App\Rules;

use App\Support\DominicanFormat;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Teléfono de 10 dígitos (809, 829, 849…), con o sin guiones. */
class DominicanPhone implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value !== null && $value !== '' && !DominicanFormat::isPhone((string) $value)) {
            $fail('El teléfono debe tener 10 dígitos, por ejemplo 809-555-1234.');
        }
    }
}
