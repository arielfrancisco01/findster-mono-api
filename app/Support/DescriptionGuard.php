<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * A descrição livre é pública (ex.: "documento dentro de uma carteira vermelha").
 * Este guarda impede que o cidadão a use para publicar dados pessoais.
 */
class DescriptionGuard
{
    /** Campos cujos valores são nomes de pessoas: verifica-se cada palavra. */
    private const PERSON_KEYS = ['nome', 'filiacao'];

    private const PARTICLES = ['de', 'da', 'do', 'dos', 'das', 'e'];

    /**
     * @param  iterable<object>  $fields  objectos com as propriedades "key" e "value"
     */
    public static function containsPersonalData(?string $text, iterable $fields = []): bool
    {
        if (blank($text)) {
            return false;
        }

        $plain = Str::lower(Str::ascii($text));
        $compact = preg_replace('/[^a-z0-9]/', '', $plain);

        // Sequências com 7 ou mais dígitos (números de documento, telefones).
        if (preg_match_all('/\d[\d\s.\-]*\d/', $plain, $matches)) {
            foreach ($matches[0] as $sequence) {
                if (strlen(preg_replace('/\D/', '', $sequence)) >= 7) {
                    return true;
                }
            }
        }

        if (preg_match('/[a-z0-9._%+\-]+@[a-z0-9.\-]+/', $plain)) {
            return true;
        }

        foreach ($fields as $field) {
            $value = Str::lower(Str::ascii((string) $field->value));
            $valueCompact = preg_replace('/[^a-z0-9]/', '', $value);

            // O valor completo do campo (número, nome...) aparece na descrição.
            if (strlen($valueCompact) >= 5 && str_contains($compact, $valueCompact)) {
                return true;
            }

            if (! in_array($field->key, self::PERSON_KEYS, true)) {
                continue;
            }

            foreach (preg_split('/[^a-z0-9]+/', $value, -1, PREG_SPLIT_NO_EMPTY) as $word) {
                if (strlen($word) >= 3
                    && ! in_array($word, self::PARTICLES, true)
                    && preg_match('/\b'.preg_quote($word, '/').'\b/', $plain)) {
                    return true;
                }
            }
        }

        return false;
    }
}
