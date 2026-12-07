<?php

namespace App\Support;

/**
 * Mascara o nome do titular para apresentação pública.
 *
 * Regra: primeiro nome e último nome; mostra os 3 primeiros caracteres de cada um
 * seguidos sempre de três asteriscos (***), qualquer que seja o tamanho do nome.
 * Nomes intermédios nunca aparecem. Nomes curtos (<= 3 caracteres) mostram apenas
 * 1 caracter, para não revelar o nome inteiro. O uso de maiúsculas/minúsculas é mantido.
 */
class NameMasker
{
    private const MASK = '***';

    public static function mask(?string $fullName): ?string
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', (string) $fullName));

        if ($name === '') {
            return null;
        }

        $parts = explode(' ', $name);
        $masked = [self::maskToken($parts[0])];

        if (count($parts) > 1) {
            $masked[] = self::maskToken($parts[array_key_last($parts)]);
        }

        return implode(' ', $masked);
    }

    private static function maskToken(string $token): string
    {
        $length = mb_strlen($token);
        $visible = $length >= 4 ? 3 : ($length >= 2 ? 1 : 0);

        return mb_substr($token, 0, $visible).self::MASK;
    }
}
