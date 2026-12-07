<?php

namespace App\Services\Ocr;

/** Motor simulado: devolve sempre as linhas indicadas. Para testes e demonstrações. */
class FakeOcrService implements OcrServiceInterface
{
    /** @param  array<int, string>  $lines */
    public function __construct(private readonly array $lines = [], private readonly float $confidence = 0.95) {}

    public function name(): string
    {
        return 'fake';
    }

    public function recognize(string $absolutePath): OcrResult
    {
        $words = [];

        foreach (array_values($this->lines) as $row => $line) {
            foreach (array_values(array_filter(explode(' ', $line), 'strlen')) as $col => $token) {
                $words[] = [
                    'text' => $token,
                    'confidence' => $this->confidence,
                    'box' => [20 + $col * 140, 20 + $row * 60, 120, 36],
                ];
            }
        }

        return OcrResult::fromWords($this->name(), $words, 1);
    }
}
