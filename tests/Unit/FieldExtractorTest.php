<?php

namespace Tests\Unit;

use App\Models\DocumentType;
use App\Models\DocumentTypeField;
use App\Services\Ocr\FakeOcrService;
use App\Services\Ocr\FieldExtractor;
use App\Services\Ocr\OcrResult;
use PHPUnit\Framework\TestCase;

class FieldExtractorTest extends TestCase
{
    private function fields(): array
    {
        return [
            new DocumentTypeField(['key' => 'nome', 'label' => 'Nome completo', 'kind' => 'text', 'ocr_labels' => ['nome completo', 'nome']]),
            new DocumentTypeField(['key' => 'numero', 'label' => 'Número', 'kind' => 'text', 'ocr_labels' => ['numero', 'n o'], 'ocr_pattern' => '/\d{9}[A-Z]{2}\d{3}/']),
            new DocumentTypeField(['key' => 'data_nascimento', 'label' => 'Data de nascimento', 'kind' => 'date', 'ocr_labels' => ['nascimento']]),
            new DocumentTypeField(['key' => 'filiacao', 'label' => 'Filiação', 'kind' => 'text', 'ocr_labels' => ['filiacao']]),
        ];
    }

    private function extract(array $lines): array
    {
        return (new FieldExtractor)->extract((new FakeOcrService($lines))->recognize('x'), $this->fields());
    }

    public function test_extrai_campos_com_o_valor_na_linha_seguinte(): void
    {
        $out = $this->extract([
            'REPÚBLICA DE ANGOLA', 'BILHETE DE IDENTIDADE',
            'NOME', 'TERESA DOMINGAS MUKUAXI',
            'N.º', '004872913LA042',
            'NASCIMENTO', '12/03/1991',
            'FILIAÇÃO', 'ALBERTO MUKUAXI E JOANA NDALA',
        ]);

        $this->assertSame('Teresa Domingas Mukuaxi', $out['nome']['value']);
        $this->assertSame('004872913LA042', $out['numero']['value']);
        $this->assertSame('1991-03-12', $out['data_nascimento']['value']);
        $this->assertSame('Alberto Mukuaxi e Joana Ndala', $out['filiacao']['value']);
        $this->assertSame(0.95, $out['nome']['confidence']);
    }

    public function test_extrai_o_valor_na_mesma_linha_do_rotulo(): void
    {
        $out = $this->extract(['Nome: Ana Bengui', 'Nascimento: 05-11-1999']);

        $this->assertSame('Ana Bengui', $out['nome']['value']);
        $this->assertSame('1999-11-05', $out['data_nascimento']['value']);
    }

    public function test_data_inexistente_nao_e_sugerida(): void
    {
        $out = $this->extract(['NASCIMENTO', '31/02/1990']);

        $this->assertArrayNotHasKey('data_nascimento', $out);
    }

    public function test_numero_e_encontrado_pelo_padrao_mesmo_sem_rotulo(): void
    {
        $out = $this->extract(['REPÚBLICA DE ANGOLA', '004872913 LA 042']);

        $this->assertSame('004872913LA042', $out['numero']['value']);
    }

    public function test_rotulo_seguido_de_outro_rotulo_nao_e_confundido_com_valor(): void
    {
        $out = $this->extract(['NOME', 'N.º', '004872913LA042']);

        $this->assertArrayNotHasKey('nome', $out);
        $this->assertSame('004872913LA042', $out['numero']['value']);
    }

    public function test_numero_com_formato_errado_nao_e_sugerido(): void
    {
        $out = $this->extract(['N.º', '12345']);

        $this->assertArrayNotHasKey('numero', $out);
    }

    public function test_detecta_o_tipo_pelas_palavras_chave(): void
    {
        $bi = new DocumentType(['slug' => 'bilhete_identidade', 'ocr_keywords' => ['bilhete de identidade']]);
        $passaporte = new DocumentType(['slug' => 'passaporte', 'ocr_keywords' => ['passaporte']]);
        $ocr = (new FakeOcrService(['REPÚBLICA DE ANGOLA', 'BILHETE DE IDENTIDADE']))->recognize('x');

        $this->assertSame($bi, (new FieldExtractor)->detectType($ocr, [$bi, $passaporte]));
    }

    public function test_tipo_ambiguo_ou_desconhecido_devolve_nulo(): void
    {
        $bi = new DocumentType(['slug' => 'bi', 'ocr_keywords' => ['identidade']]);
        $outro = new DocumentType(['slug' => 'outro', 'ocr_keywords' => ['identidade']]);

        $this->assertNull((new FieldExtractor)->detectType((new FakeOcrService(['IDENTIDADE']))->recognize('x'), [$bi, $outro]));
        $this->assertNull((new FieldExtractor)->detectType((new FakeOcrService(['TEXTO QUALQUER']))->recognize('x'), [$bi]));
    }

    /**
     * Geometria de uma fotografia real de BI (texto substituído por dados fictícios): nome em 2 linhas,
     * "q" solto antes do apelido, filiação em 5 linhas com "e", texto "ASSINATURA DO TITULAR" na coluna
     * da direita, rótulo do número ("Bilhete de Identidade Nº") e ruído de baixa confiança.
     */
    public function test_cartao_com_valores_em_varias_linhas_e_ruido(): void
    {
        $w = fn (string $t, int $x, int $y, int $wd, int $h, float $c) => ['text' => $t, 'confidence' => $c, 'box' => [$x, $y, $wd, $h]];

        $ocr = OcrResult::fromWords('teste', [
            $w('BILHETE', 380, 98, 150, 30, 0.96), $w('DE', 545, 98, 40, 30, 0.97), $w('IDENTIDADE', 600, 98, 200, 30, 0.96),
            $w('Nome', 175, 249, 82, 21, 0.97), $w('Completo', 268, 248, 139, 27, 0.96), $w('Q', 420, 250, 20, 22, 0.68),
            $w('MARIA', 176, 282, 130, 23, 0.93), $w('CELESTE', 320, 282, 170, 22, 0.91),
            $w('q', 140, 316, 16, 26, 0.78), $w('BAMBI', 177, 317, 110, 23, 0.93), $w('KIALA', 300, 316, 120, 23, 0.90), $w('É', 470, 318, 20, 22, 0.59),
            $w('Filiação', 177, 353, 110, 26, 0.97),
            $w('ANTONIO', 178, 386, 150, 23, 0.96),
            $w('JOSE', 179, 421, 90, 23, 0.93), $w('KIALA', 299, 419, 101, 23, 0.91), $w('Er', 945, 440, 64, 27, 0.24),
            $w('e', 180, 462, 16, 20, 0.96),
            $w('ROSA', 180, 489, 100, 24, 0.92),
            $w('NZOLA', 181, 524, 120, 24, 0.92), $w('ASSINATURA', 838, 533, 139, 21, 0.95), $w('DO', 983, 533, 31, 19, 0.97), $w('TITULAR', 1023, 531, 87, 18, 0.96),
            $w('Bilhete', 182, 560, 98, 22, 0.97), $w('de', 290, 558, 33, 22, 0.97), $w('Identidade', 334, 554, 148, 25, 0.96), $w('Nº', 492, 552, 32, 24, 0.97),
            $w('004872913LA042', 186, 593, 340, 38, 0.89), $w('Teeth', 860, 587, 81, 46, 0.17),
        ]);

        $fields = [
            new DocumentTypeField(['key' => 'nome', 'label' => 'Nome completo', 'kind' => 'text', 'ocr_labels' => ['nome completo', 'nome'], 'ocr_max_lines' => 3]),
            new DocumentTypeField(['key' => 'numero', 'label' => 'Número', 'kind' => 'text', 'ocr_labels' => ['bilhete de identidade n o', 'numero'], 'ocr_pattern' => '/\d{9}[A-Z]{2}\d{3}/']),
            new DocumentTypeField(['key' => 'filiacao', 'label' => 'Filiação', 'kind' => 'text', 'ocr_labels' => ['filiacao'], 'ocr_max_lines' => 6]),
        ];

        $out = (new FieldExtractor)->extract($ocr, $fields);

        $this->assertSame('Maria Celeste Bambi Kiala', $out['nome']['value']);          // 2 linhas unidas, sem o "q" nem o "É"
        $this->assertSame('Antonio Jose Kiala e Rosa Nzola', $out['filiacao']['value']); // 5 linhas, sem "ASSINATURA DO TITULAR"
        $this->assertSame('004872913LA042', $out['numero']['value']);
    }

    public function test_limite_de_linhas_do_campo_e_respeitado(): void
    {
        $fields = [new DocumentTypeField(['key' => 'nome', 'label' => 'Nome', 'kind' => 'text', 'ocr_labels' => ['nome'], 'ocr_max_lines' => 1])];

        $out = (new FieldExtractor)->extract((new FakeOcrService(['NOME', 'ANA BENGUI', 'MARIA LUISA']))->recognize('x'), $fields);

        $this->assertSame('Ana Bengui', $out['nome']['value']);
    }

    public function test_maiusculas_com_particula_minuscula_sao_arrumadas(): void
    {
        $fields = [new DocumentTypeField(['key' => 'filiacao', 'label' => 'Filiação', 'kind' => 'text', 'ocr_labels' => ['filiacao'], 'ocr_max_lines' => 3])];

        $out = (new FieldExtractor)->extract((new FakeOcrService(['FILIAÇÃO', 'GUILHERME BENGO', 'e', 'MAKINDO']))->recognize('x'), $fields);

        $this->assertSame('Guilherme Bengo e Makindo', $out['filiacao']['value']);
    }
}
