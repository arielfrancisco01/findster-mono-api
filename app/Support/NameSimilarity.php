<?php

namespace App\Support;

/**
 * Semelhança entre dois nomes, de 0 a 1. Ignora a ordem das palavras, acentos e partículas,
 * e tolera pequenos erros de leitura (ex.: "Anna" / "Ana").
 */
class NameSimilarity
{
    /** Semelhança mínima entre duas palavras para contarem como a mesma. */
    private const TOKEN_MIN = 0.75;

    public static function compare(?string $a, ?string $b): float
    {
        $x = Normalizer::nameTokens($a);
        $y = Normalizer::nameTokens($b);

        if ($x === [] || $y === []) {
            return 0.0;
        }

        $sx = $x;
        $sy = $y;
        sort($sx);
        sort($sy);

        // Nomes iguais (qualquer ordem). Um nome de uma só palavra não identifica ninguém.
        if ($sx === $sy) {
            return count($x) >= 2 ? 1.0 : 0.0;
        }

        [$short, $long] = count($x) <= count($y) ? [$x, $y] : [$y, $x];

        $used = [];
        $matched = 0;
        $sum = 0.0;

        foreach ($short as $token) {
            $best = null;
            $bestSimilarity = 0.0;

            foreach ($long as $i => $other) {
                if (isset($used[$i])) {
                    continue;
                }

                $similarity = self::tokenSimilarity($token, $other);

                if ($similarity > $bestSimilarity) {
                    $bestSimilarity = $similarity;
                    $best = $i;
                }
            }

            if ($best !== null && $bestSimilarity >= self::TOKEN_MIN) {
                $used[$best] = true;
                $matched++;
                $sum += $bestSimilarity;
            }
        }

        // Uma única palavra em comum (ex.: só o primeiro nome) não identifica ninguém.
        if ($matched < 2) {
            return 0.0;
        }

        $coverage = $matched / count($short);
        $completeness = $matched / count($long);
        $average = $sum / $matched;

        return round($coverage * $average * (0.7 + 0.3 * $completeness), 4);
    }

    private static function tokenSimilarity(string $a, string $b): float
    {
        if ($a === $b) {
            return 1.0;
        }

        $longest = max(strlen($a), strlen($b));

        return 1 - (levenshtein($a, $b) / $longest);
    }
}
