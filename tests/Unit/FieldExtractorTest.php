<?php

namespace Tests\Unit;

use App\Models\DocumentType;
use App\Models\DocumentTypeField;
use App\Services\Ocr\FakeOcrService;
use App\Services\Ocr\FieldExtractor;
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
}
