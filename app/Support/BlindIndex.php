<?php

namespace App\Support;

use RuntimeException;

/**
 * Índice cego: HMAC-SHA256 do valor normalizado, com uma chave secreta própria.
 *
 * O valor original continua cifrado; este hash só serve para procurar registos com o mesmo
 * número (igualdade exacta) sem o decifrar. Sem a chave não é possível recalcular nem testar números.
 */
class BlindIndex
{
    /** Hash de um valor já normalizado. */
    public static function hash(string $normalized): string
    {
        return hash_hmac('sha256', $normalized, self::key());
    }

    /** Normaliza um número de documento e devolve o hash; null se for vazio ou demasiado curto. */
    public static function forIdentifier(?string $value): ?string
    {
        $normalized = Normalizer::identifier($value);

        if (strlen($normalized) < Normalizer::MIN_IDENTIFIER_LENGTH) {
            return null;
        }

        return self::hash($normalized);
    }

    private static function key(): string
    {
        $key = (string) config('findster.blind_index_key');

        if ($key === '') {
            // Em desenvolvimento e testes, deriva-se da APP_KEY para não bloquear o arranque.
            if (app()->environment('local', 'testing')) {
                return hash_hkdf('sha256', (string) config('app.key'), 32, 'findster-blind-index');
            }

            throw new RuntimeException('BLIND_INDEX_KEY não está definida no .env (obrigatória fora do ambiente local).');
        }

        if (str_starts_with($key, 'base64:')) {
            $key = (string) base64_decode(substr($key, 7), true);
        }

        return $key;
    }
}
