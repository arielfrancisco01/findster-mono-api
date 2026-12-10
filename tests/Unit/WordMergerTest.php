<?php

namespace Tests\Unit;

use App\Services\Ocr\WordMerger;
use PHPUnit\Framework\TestCase;

class WordMergerTest extends TestCase
{
    private function word(string $text, float $confidence, int $x, int $y, int $w = 100, int $h = 30): array
    {
        return ['text' => $text, 'confidence' => $confidence, 'box' => [$x, $y, $w, $h]];
    }

    public function test_palavras_em_sitios_diferentes_juntam_se(): void
    {
        $merged = WordMerger::merge([
            [$this->word('NOME', 0.9, 10, 10)],
            [$this->word('NUMERO', 0.9, 10, 200)],
        ]);

        $this->assertCount(2, $merged);
    }

    public function test_no_mesmo_sitio_ganha_a_palavra_de_maior_confianca(): void
    {
        $merged = WordMerger::merge([
            [$this->word('8ilhete', 0.55, 100, 100)],
            [$this->word('Bilhete', 0.97, 102, 101)],
        ]);

        $this->assertCount(1, $merged);
        $this->assertSame('Bilhete', $merged[0]['text']);
    }

    public function test_a_mesma_palavra_nas_duas_leituras_aparece_uma_vez(): void
    {
        $merged = WordMerger::merge([
            [$this->word('FRANCISCO', 0.93, 176, 282, 177, 23)],
            [$this->word('FRANCISCO', 0.93, 177, 283, 176, 22)],
        ]);

        $this->assertCount(1, $merged);
    }

    public function test_ruido_de_baixa_confianca_nao_tapa_palavras_boas(): void
    {
        $merged = WordMerger::merge([
            [$this->word('tear', 0.08, 180, 560, 120, 25)],        // lixo da leitura normal
            [$this->word('Bilhete', 0.97, 182, 560, 98, 22)],      // leitura correcta da outra
        ], 0.3);

        $this->assertCount(1, $merged);
        $this->assertSame('Bilhete', $merged[0]['text']);
    }

    public function test_sem_palavras(): void
    {
        $this->assertSame([], WordMerger::merge([[], []]));
    }
}
