<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Nome de pessoa: letras (com acentos), espaços, hífen, apóstrofo e ponto; pelo menos três letras. */
class PersonName implements ValidationRule
{
    public const MESSAGE = 'Indique um nome válido, com pelo menos três letras (sem números nem símbolos).';

    public static function passes(string $value): bool
    {
        return preg_match('/^\p{L}(?:[\p{L}\p{M} .\'’\-])*$/u', $value) === 1
            && preg_match_all('/\p{L}/u', $value) >= 3;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::passes(trim($value))) {
            $fail(self::MESSAGE);
        }
    }
}
