<?php

namespace App\Services\Ocr;

/**
 * Junta várias leituras da mesma imagem. Cada motor/configuração acerta onde o outro falha
 * (ex.: a leitura normal falha na zona amarela de um BI; a binarização adaptativa lê-a bem).
 *
 * Regra: palavras fracas são descartadas; entre palavras que ocupam o mesmo sítio ganha a de maior
 * confiança; palavras em sítios diferentes juntam-se todas.
 */
final class WordMerger
{
    /**
     * @param  array<int, array<int, array>>  $passes  lista de leituras (cada uma, uma lista de palavras)
     * @return array<int, array>
     */
    public static function merge(array $passes, float $minConfidence = 0.3): array
    {
        $candidates = [];

        foreach ($passes as $words) {
            foreach ($words as $word) {
                if ($word['confidence'] >= $minConfidence) {
                    $candidates[] = $word;
                }
            }
        }

        usort($candidates, fn ($a, $b) => [$b['confidence'], mb_strlen($b['text'])] <=> [$a['confidence'], mb_strlen($a['text'])]);

        $accepted = [];

        foreach ($candidates as $candidate) {
            foreach ($accepted as $existing) {
                if (self::overlap($candidate['box'], $existing['box']) > 0.5) {
                    continue 2;
                }
            }

            $accepted[] = $candidate;
        }

        return $accepted;
    }

    /** Área da intersecção a dividir pela área da caixa mais pequena (0 a 1). */
    private static function overlap(array $a, array $b): float
    {
        $x1 = max($a[0], $b[0]);
        $y1 = max($a[1], $b[1]);
        $x2 = min($a[0] + $a[2], $b[0] + $b[2]);
        $y2 = min($a[1] + $a[3], $b[1] + $b[3]);

        if ($x2 <= $x1 || $y2 <= $y1) {
            return 0.0;
        }

        $smaller = min($a[2] * $a[3], $b[2] * $b[3]);

        return $smaller > 0 ? (($x2 - $x1) * ($y2 - $y1)) / $smaller : 0.0;
    }
}
