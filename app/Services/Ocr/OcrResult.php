<?php

namespace App\Services\Ocr;

/**
 * Resultado normalizado, igual para todos os motores.
 *
 * Palavra: ['text' => string, 'confidence' => float 0..1, 'box' => [x, y, largura, altura]]
 * Linha:   ['text', 'confidence', 'box', 'words']  (construída a partir das palavras)
 *
 * A confiança é a confiança do reconhecimento do texto. Não prova a titularidade do documento.
 */
final class OcrResult
{
    /**
     * @param  array<int, array>  $lines
     * @param  array<int, array>  $words
     */
    public function __construct(
        public readonly string $engine,
        public readonly string $text,
        public readonly array $lines,
        public readonly array $words,
        public readonly int $durationMs,
        /** Linhas da MRZ lidas por uma leitura dedicada (só passaportes). Ficam à parte: não se guardam nem se misturam com as linhas normais. */
        public readonly array $mrzLines = [],
    ) {}

    public function averageConfidence(): float
    {
        if ($this->words === []) {
            return 0.0;
        }

        return array_sum(array_column($this->words, 'confidence')) / count($this->words);
    }

    /** Agrupa palavras em linhas (por posição vertical) e as linhas por ordem de leitura. */
    public static function fromWords(string $engine, array $words, int $durationMs = 0): self
    {
        $words = array_values(array_filter($words, fn ($w) => trim((string) $w['text']) !== ''));

        if ($words === []) {
            return new self($engine, '', [], [], $durationMs);
        }

        $heights = array_map(fn ($w) => max(1, $w['box'][3]), $words);
        sort($heights);
        $tolerance = max(4.0, 0.6 * $heights[intdiv(count($heights), 2)]);

        usort($words, fn ($a, $b) => ($a['box'][1] + $a['box'][3] / 2) <=> ($b['box'][1] + $b['box'][3] / 2));

        $groups = [];
        $current = [];
        $sum = 0.0;

        foreach ($words as $word) {
            $centre = $word['box'][1] + $word['box'][3] / 2;

            if ($current !== [] && abs($centre - $sum / count($current)) > $tolerance) {
                $groups[] = $current;
                $current = [];
                $sum = 0.0;
            }

            $current[] = $word;
            $sum += $centre;
        }
        $groups[] = $current;

        $lines = [];
        foreach ($groups as $group) {
            usort($group, fn ($a, $b) => $a['box'][0] <=> $b['box'][0]);

            $x1 = min(array_map(fn ($w) => $w['box'][0], $group));
            $y1 = min(array_map(fn ($w) => $w['box'][1], $group));
            $x2 = max(array_map(fn ($w) => $w['box'][0] + $w['box'][2], $group));
            $y2 = max(array_map(fn ($w) => $w['box'][1] + $w['box'][3], $group));

            $lines[] = [
                'text' => implode(' ', array_column($group, 'text')),
                'confidence' => array_sum(array_column($group, 'confidence')) / count($group),
                'box' => [$x1, $y1, $x2 - $x1, $y2 - $y1],
                'words' => $group,
            ];
        }

        return new self($engine, implode("\n", array_column($lines, 'text')), $lines, $words, $durationMs);
    }

    /**
     * Só as linhas (e palavras) que começam entre $from e $to (posição vertical). Serve para isolar um
     * documento quando a mesma fotografia mostra dois (ex.: BI em cima e carta de condução em baixo).
     */
    public function restrictToBand(float $from, ?float $to): self
    {
        $inBand = fn (float $y) => $y >= $from && ($to === null || $y < $to);

        $lines = array_values(array_filter($this->lines, fn ($l) => $inBand((float) $l['box'][1])));
        $words = array_values(array_filter($this->words, fn ($w) => $inBand($w['box'][1] + $w['box'][3] / 2)));

        return new self($this->engine, implode("\n", array_column($lines, 'text')), $lines, $words, $this->durationMs, $this->mrzLines);
    }

    /** Cópia com as linhas da MRZ lidas por uma leitura dedicada. @param  list<string>  $mrzLines */
    public function withMrzLines(array $mrzLines): self
    {
        return new self($this->engine, $this->text, $this->lines, $this->words, $this->durationMs, $mrzLines);
    }

    /** Versão para guardar (as palavras ficam só em "words"). */
    public function toArray(): array
    {
        return [
            'text' => $this->text,
            'lines' => array_map(fn ($l) => [
                'text' => $l['text'],
                'confidence' => round($l['confidence'], 3),
                'box' => $l['box'],
            ], $this->lines),
            'words' => $this->words,
        ];
    }
}
