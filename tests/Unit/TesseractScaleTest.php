<?php

namespace Tests\Unit;

use App\Services\Ocr\TesseractOcrService;
use PHPUnit\Framework\TestCase;

class TesseractScaleTest extends TestCase
{
    public function test_as_caixas_lidas_na_copia_ampliada_voltam_a_escala_original(): void
    {
        $words = [['text' => 'MOISES', 'confidence' => 0.8, 'box' => [200, 140, 301, 85]]];

        $scaled = TesseractOcrService::scaleBoxes($words, 2);

        $this->assertSame([100, 70, 151, 43], $scaled[0]['box']); // x, y, largura, altura (arredondados)
        $this->assertSame('MOISES', $scaled[0]['text']);
        $this->assertSame(0.8, $scaled[0]['confidence']);
    }

    public function test_sem_ampliacao_as_caixas_ficam_iguais(): void
    {
        $words = [['text' => 'A', 'confidence' => 0.9, 'box' => [10, 20, 30, 40]]];

        $this->assertSame($words, TesseractOcrService::scaleBoxes($words, 1));
    }
}
