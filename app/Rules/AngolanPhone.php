<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Telemóvel (9…) e, se permitido, rede fixa (2…), com ou sem indicativo. */
class AngolanPhone implements ValidationRule
{
    public function __construct(private readonly bool $allowLandline = false) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $first = $this->allowLandline ? '[29]' : '9';

        if (! is_string($value) || preg_match('/^(\+244|00244)?'.$first.'\d{8}$/', preg_replace('/[\s\-]+/', '', $value)) !== 1) {
            $fail('Telefone inválido. Exemplo: +244 923 000 000.');
        }
    }
}
