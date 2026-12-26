<?php

namespace App\Services\Matching;

use App\Support\NameSimilarity;
use DateTimeImmutable;

/**
 * Compara um perdido com um achado e devolve uma pontuação de 0 a 100.
 * Não acede à base de dados: recebe perfis já preparados (por isso é fácil de testar).
 */
final class MatchScorer
{
    private array $config;

    public function __construct(?array $config = null)
    {
        $this->config = $config ?? config('matching');
    }

    /**
     * Só há correspondência se o número do documento for EXACTAMENTE o mesmo (sem tolerância a erros).
     * O nome, os restantes campos e o contexto só reforçam ou enfraquecem essa correspondência.
     *
     * @return array{score: int, breakdown: array<string, mixed>}|null
     */
    public function score(MatchProfile $lost, MatchProfile $found): ?array
    {
        // Tipos de documento diferentes nunca correspondem.
        if ($lost->typeId !== null && $found->typeId !== null && $lost->typeId !== $found->typeId) {
            return null;
        }

        if ($lost->identifier === null || $lost->identifier !== $found->identifier) {
            return null;
        }

        $w = $this->config['weights'];
        $penalties = $this->config['penalties'];
        $points = (float) $w['identifier'];
        $breakdown = ['identifier' => 'exact', 'name' => null, 'secondary' => null, 'municipality' => false, 'date' => false];

        // Nome (reforça; um nome muito diferente com o mesmo número fica «provável», não «forte»)
        if ($lost->name !== null && $found->name !== null) {
            $similarity = NameSimilarity::compare($lost->name, $found->name);
            $breakdown['name'] = round($similarity, 2);

            if ($similarity >= $this->config['name_min_similarity']) {
                $points += $w['name'] * $similarity;
            }
        }

        // Outros campos presentes nos dois registos
        $shared = array_intersect_key($lost->secondary, $found->secondary);
        if ($shared !== []) {
            $equal = 0;
            foreach ($shared as $key => $value) {
                if ($value === $found->secondary[$key]) {
                    $equal++;
                } elseif (in_array($key, $this->config['strict_fields'], true)) {
                    $points -= $penalties['strict_field_mismatch'];
                }
            }

            $points += $w['secondary'] * ($equal / count($shared));
            $breakdown['secondary'] = ['equal' => $equal, 'compared' => count($shared)];
        }

        // Contexto (opcional: num perdido a data e a zona podem não ser conhecidas)
        if ($lost->municipalityId !== null && $lost->municipalityId === $found->municipalityId) {
            $points += $w['municipality'];
            $breakdown['municipality'] = true;
        }

        if ($this->dateIsPlausible($lost->eventDate, $found->eventDate)) {
            $points += $w['date'];
            $breakdown['date'] = true;
        }

        return ['score' => (int) round(max(0, min(100, $points))), 'breakdown' => $breakdown];
    }

    /** O achado é posterior à perda (com tolerância) e dentro da janela máxima. */
    private function dateIsPlausible(?string $lostDate, ?string $foundDate): bool
    {
        if ($lostDate === null || $foundDate === null) {
            return false;
        }

        $days = (new DateTimeImmutable($foundDate))->diff(new DateTimeImmutable($lostDate))->days;
        $signed = new DateTimeImmutable($foundDate) >= new DateTimeImmutable($lostDate) ? $days : -$days;

        return $signed >= -$this->config['tolerance_days'] && $signed <= $this->config['window_days'];
    }
}
