<?php

namespace App\Enums;

/** Força da correspondência entre um perdido e um achado. */
enum MatchClassification: string
{
    case Forte = 'forte';
    case Provavel = 'provavel';
    case Fraca = 'fraca';

    /** Classe correspondente a uma pontuação; null se estiver abaixo do mínimo. */
    public static function fromScore(int|float $score): ?self
    {
        $thresholds = config('matching.thresholds');

        return match (true) {
            $score >= $thresholds['forte'] => self::Forte,
            $score >= $thresholds['provavel'] => self::Provavel,
            $score >= $thresholds['fraca'] => self::Fraca,
            default => null,
        };
    }

    public function rank(): int
    {
        return match ($this) {
            self::Fraca => 1,
            self::Provavel => 2,
            self::Forte => 3,
        };
    }
}
