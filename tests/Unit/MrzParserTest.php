<?php

namespace Tests\Unit;

use App\Services\Ocr\MrzParser;
use PHPUnit\Framework\TestCase;

class MrzParserTest extends TestCase
{
    /** Constrói uma MRZ válida (TD3, 2 linhas de 44) com os dígitos de controlo calculados. @return array{0: string, 1: string} */
    private function mrz(string $surname = 'SOUZA', string $given = 'MARIA<ANA', string $number = 'N1234567', string $birth = '900315', string $expiry = '320101'): array
    {
        $line1 = str_pad('PNAGO'.$surname.'<<'.$given, 44, '<');
        $num = str_pad($number, 9, '<');
        $personal = str_repeat('<', 14);
        $c = fn (string $s) => MrzParser::checkDigit($s);

        $line2 = $num.$c($num).'AGO'.$birth.$c($birth).'F'.$expiry.$c($expiry).$personal.$c($personal).'0';

        return [$line1, $line2];
    }

    public function test_digito_de_controlo_confere_com_o_exemplo_da_norma_icao(): void
    {
        // Exemplo público da norma ICAO 9303 (titular fictício «ERIKSSON ANNA MARIA»): o número tem 9 caracteres.
        $this->assertSame(6, MrzParser::checkDigit('L898902C3'));
        $this->assertSame(2, MrzParser::checkDigit('740812'));
        $this->assertSame(9, MrzParser::checkDigit('120415'));
    }

    public function test_exemplo_icao_completo(): void
    {
        $r = MrzParser::parse([
            'P<UTOERIKSSON<<ANNA<MARIA<<<<<<<<<<<<<<<<<<<',
            'L898902C36UTO7408122F1204159ZE184226B<<<<<10',
        ]);

        $this->assertSame('ANNA MARIA', $r['given']);
        $this->assertSame('ERIKSSON', $r['surname']);
        $this->assertTrue($r['surname_complete']);
        $this->assertSame('L898902C3', $r['number']);
        $this->assertTrue($r['number_valid']);
        $this->assertSame('UTO', $r['nationality']);
        $this->assertSame('1974-08-12', $r['birth']);
        $this->assertSame('2012-04-15', $r['expiry']);
        $this->assertTrue($r['expiry_valid']);
    }

    public function test_passaporte_angolano_com_dados_inventados(): void
    {
        [$l1, $l2] = $this->mrz();
        $r = MrzParser::parse([$l1, $l2]);

        $this->assertSame('MARIA ANA', $r['given']);
        $this->assertSame('SOUZA', $r['surname']);
        $this->assertSame('N1234567', $r['number']);
        $this->assertTrue($r['number_valid']);
        $this->assertSame('AGO', $r['nationality']);
        $this->assertSame('1990-03-15', $r['birth']);
        $this->assertSame('2032-01-01', $r['expiry']);
    }

    public function test_aceita_a_leitura_com_erros_tipicos_do_ocr(): void
    {
        [$l1, $l2] = $this->mrz();

        // Em campos numéricos o OCR troca 0 por O; o «<» isolado vem como K ou X.
        $noisy2 = str_replace('AGO900315', 'AGO9OO315', $l2);
        $noisy1 = str_replace('MARIA<ANA', 'MARIAKANA', $l1);

        $r = MrzParser::parse([$noisy1, $noisy2]);

        $this->assertSame('1990-03-15', $r['birth']);
        $this->assertSame('2032-01-01', $r['expiry']);
        $this->assertSame('N1234567', $r['number']);
    }

    public function test_linha_sem_o_inicio_aproveita_so_o_que_valida(): void
    {
        [, $l2] = $this->mrz();

        // O início de cada linha perde-se muitas vezes numa fotografia: sobra o fim da linha 2.
        $r = MrzParser::parse([substr($l2, 10)]);

        $this->assertNull($r['number']); // o número perdeu-se: nunca se inventa
        $this->assertFalse($r['number_valid']);
        $this->assertSame('2032-01-01', $r['expiry']);
        $this->assertTrue($r['expiry_valid']);
        $this->assertSame('1990-03-15', $r['birth']);
    }

    public function test_apelido_truncado_nao_e_dado_como_completo(): void
    {
        [$l1] = $this->mrz();

        $r = MrzParser::parse([substr($l1, 8)]); // «...UZA<<MARIA<ANA<<<»

        $this->assertSame('MARIA ANA', $r['given']);
        $this->assertFalse($r['surname_complete']);
    }

    public function test_digito_de_controlo_errado_invalida_o_valor(): void
    {
        [, $l2] = $this->mrz();

        // Estraga um algarismo da validade: o dígito de controlo já não confere.
        $bad = substr_replace($l2, '9', 22, 1);
        $r = MrzParser::parse([$bad]);

        $this->assertNull($r['expiry'] ?? null);
        $this->assertFalse($r['expiry_valid'] ?? false);
    }

    public function test_texto_que_nao_e_mrz_devolve_null(): void
    {
        $this->assertNull(MrzParser::parse(['REPÚBLICA DE ANGOLA', 'PASSAPORTE / PASSPORT', 'WILTON VIEGAS']));
        $this->assertNull(MrzParser::parse([]));
    }
}
