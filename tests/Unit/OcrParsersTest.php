<?php

namespace Tests\Unit;

use App\Exceptions\OcrException;
use App\Services\Ocr\GoogleVisionOcrService;
use App\Services\Ocr\OcrResult;
use App\Services\Ocr\TesseractOcrService;
use Tests\TestCase;

class OcrParsersTest extends TestCase
{
    public function test_tesseract_tsv_e_convertido_em_palavras(): void
    {
        $tsv = "level\tpage_num\tblock_num\tpar_num\tline_num\tword_num\tleft\ttop\twidth\theight\tconf\ttext\n"
            ."1\t1\t0\t0\t0\t0\t0\t0\t1000\t630\t-1\t\n"
            ."5\t1\t1\t1\t1\t1\t100\t50\t200\t40\t96.5\tTeresa\n"
            ."5\t1\t1\t1\t1\t2\t320\t52\t180\t40\t91\tMukuaxi\n"
            ."5\t1\t1\t1\t2\t1\t100\t120\t90\t40\t-1\t \n";

        $words = TesseractOcrService::parseTsv($tsv);

        $this->assertCount(2, $words);
        $this->assertSame('Teresa', $words[0]['text']);
        $this->assertSame(0.965, $words[0]['confidence']);
        $this->assertSame([100, 50, 200, 40], $words[0]['box']);
    }

    public function test_resposta_da_google_e_convertida_em_palavras(): void
    {
        
        $json = ['responses' =>
                    [
                        ['fullTextAnnotation' =>
                            ['pages' => 
                                [
                                    ['blocks' => 
                                        [
                                            ['paragraphs' => 
                                                [
                                                    ['words' => 
                                                        [
                                                            [
                                                                'confidence' => 0.98,
                                                                'boundingBox' => 
                                                                    [
                                                                        'vertices' => 
                                                                            [
                                                                                ['x' => 10, 'y' => 20],
                                                                                ['x' => 110, 'y' => 20],
                                                                                ['x' => 110, 'y' => 60],
                                                                                ['x' => 10, 'y' => 60]
                                                                            ]
                                                                    ],
                                                                'symbols' =>
                                                                    [
                                                                        ['text' => 'N'],
                                                                        ['text' => '.'],
                                                                        ['text' => 'º']
                                                                    ],
                                                            ],
                                                        ],
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ];

        $words = GoogleVisionOcrService::parseResponse($json);

        $this->assertCount(1, $words);
        $this->assertSame('N.º', $words[0]['text']);
        $this->assertSame(0.98, $words[0]['confidence']);
        $this->assertSame([10, 20, 100, 40], $words[0]['box']);
    }

    public function test_erro_da_google_gera_excepcao_sem_dados_pessoais(): void
    {
        $this->expectException(OcrException::class);

        GoogleVisionOcrService::parseResponse(['responses' => [['error' => ['code' => 3, 'message' => 'x']]]]);
    }

    public function test_palavras_sao_agrupadas_em_linhas_por_ordem_de_leitura(): void
    {
        $word = fn (string $t, int $x, int $y) => ['text' => $t, 'confidence' => 0.9, 'box' => [$x, $y, 100, 30]];

        // Fora de ordem de propósito.
        $result = OcrResult::fromWords('teste', [
            $word('MUKUAXI', 300, 102),
            $word('NOME', 20, 20),
            $word('TERESA', 20, 100),
        ]);

        $this->assertCount(2, $result->lines);
        $this->assertSame("NOME\nTERESA MUKUAXI", $result->text);
        $this->assertEqualsWithDelta(0.9, $result->averageConfidence(), 0.0001);
    }

    public function test_resultado_vazio(): void
    {
        $result = OcrResult::fromWords('teste', []);

        $this->assertSame('', $result->text);
        $this->assertSame(0.0, $result->averageConfidence());
    }

    public function test_deteta_se_a_saida_do_tesseract_e_tsv(): void
    {
        $this->assertTrue(TesseractOcrService::hasTsvHeader("level\tpage_num\tblock_num\n1\t1"));
        $this->assertTrue(TesseractOcrService::hasTsvHeader("\xEF\xBB\xBFlevel\tpage_num"));
        // Texto simples (o que sai quando a configuração "tsv" não é encontrada).
        $this->assertFalse(TesseractOcrService::hasTsvHeader("REPÚBLICA DE ANGOLA\n\nBILHETE DE IDENTIDADE"));
        $this->assertFalse(TesseractOcrService::hasTsvHeader(''));
    }
}
