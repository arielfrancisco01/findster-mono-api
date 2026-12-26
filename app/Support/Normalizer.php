<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Normalização usada na comparação entre registos. Ignora acentos, maiúsculas e pontuação.
 */
class Normalizer
{
    /** Números mais curtos do que isto não são indexados nem comparados (demasiado genéricos). */
    public const MIN_IDENTIFIER_LENGTH = 6;

    private const PARTICLES = ['de', 'da', 'do', 'dos', 'das', 'e'];

    /** Texto livre: minúsculas, sem acentos, só letras e dígitos separados por um espaço. */
    public static function text(?string $value): string
    {
        $plain = Str::lower(Str::ascii((string) $value));

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $plain));
    }

    /** Número de documento: maiúsculas, só letras e dígitos (ex.: "005123456 la-041" -> "005123456LA041"). */
    public static function identifier(?string $value): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', Str::upper(Str::ascii((string) $value)));
    }

    /**
     * Palavras de um nome, sem partículas (de, da, do...) nem palavras de uma só letra.
     *
     * @return list<string>
     */
    public static function nameTokens(?string $value): array
    {
        $tokens = explode(' ', self::text($value));

        return array_values(array_filter(
            $tokens,
            fn (string $t) => strlen($t) >= 2 && ! in_array($t, self::PARTICLES, true)
        ));
    }
}
