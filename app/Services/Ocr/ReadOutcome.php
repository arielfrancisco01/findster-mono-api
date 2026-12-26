<?php

namespace App\Services\Ocr;

/** Tudo o que saiu de ler uma fotografia: o texto, que documento é, e (só se o tipo foi confirmado) os campos. */
final class ReadOutcome
{
    /**
     * @param  array<string, array{label: string, value: string, confidence: float}>  $suggestions
     * @param  int  $rotation  graus que foi preciso rodar a fotografia (0 se estava na posição certa)
     */
    public function __construct(
        public readonly OcrResult $result,
        public readonly TypeDetection $detection,
        public readonly TypeResolution $resolution,
        public readonly int $rotation,
        public readonly array $suggestions,
    ) {}
}
