<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Texto livre com conteúdo: não aceita só símbolos ou pontuação. */
class Meaningful implements ValidationRule
{
    public function __construct(private readonly int $minimum = 2) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match_all('/[\p{L}\p{N}]/u', $value) < $this->minimum) {
            $fail($this->minimum === 1
                ? 'Escreva uma resposta com letras ou números.'
                : "Escreva um texto válido, com pelo menos {$this->minimum} letras ou números.");
        }
    }
}
