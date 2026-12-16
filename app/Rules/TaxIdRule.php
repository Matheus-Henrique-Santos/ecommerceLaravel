<?php

namespace App\Rules;

use App\Support\TaxId;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class TaxIdRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || TaxId::normalize($value) === null) {
            $fail('Informe um CPF ou CNPJ válido.');
        }
    }
}
