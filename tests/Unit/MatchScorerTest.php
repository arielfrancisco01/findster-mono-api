<?php

namespace Tests\Unit;

use App\Services\Matching\MatchProfile;
use App\Services\Matching\MatchScorer;
use PHPUnit\Framework\TestCase;

class MatchScorerTest extends TestCase
{
    private MatchScorer $scorer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->scorer = new MatchScorer(require __DIR__.'/../../config/matching.php');
    }

    private function profile(array $o = []): MatchProfile
    {
        return new MatchProfile(
            $o['type'] ?? 1,
            array_key_exists('municipality', $o) ? $o['municipality'] : 5,
            array_key_exists('date', $o) ? $o['date'] : '2026-12-01',
            array_key_exists('name', $o) ? $o['name'] : 'Ana Bengui',
            array_key_exists('identifier', $o) ? $o['identifier'] : '005123456LA041',
            $o['secondary'] ?? [],
        );
    }

    public function test_numero_e_nome_iguais_no_mesmo_municipio_e_forte(): void
    {
        $result = $this->scorer->score($this->profile(), $this->profile(['date' => '2026-12-05']));

        $this->assertSame(100, $result['score']);
        $this->assertSame('exact', $result['breakdown']['identifier']);
    }

    public function test_so_numero_igual_e_provavel_mas_nao_forte(): void
    {
        $result = $this->scorer->score($this->profile(), $this->profile(['name' => null, 'municipality' => 9, 'date' => '2026-12-05']));

        $this->assertSame(60, $result['score']); // 55 + 5 (data)
    }

    public function test_o_numero_tem_de_ser_exactamente_o_mesmo(): void
    {
        // Um carácter de diferença: sem tolerância, não há correspondência.
        $this->assertNull($this->scorer->score($this->profile(), $this->profile(['identifier' => '005123456LA04I'])));
        $this->assertNull($this->scorer->score($this->profile(), $this->profile(['identifier' => '009999999LA001'])));
    }

    public function test_sem_numero_nao_ha_correspondencia_mesmo_com_nome_igual(): void
    {
        $this->assertNull($this->scorer->score($this->profile(['identifier' => null]), $this->profile(['identifier' => null])));
        $this->assertNull($this->scorer->score($this->profile(), $this->profile(['identifier' => null])));
    }

    public function test_nome_muito_diferente_com_o_mesmo_numero_fica_provavel_nao_forte(): void
    {
        $result = $this->scorer->score($this->profile(), $this->profile(['name' => 'Pedro Quimbanda']));

        $this->assertSame(65, $result['score']); // 55 + município 5 + data 5
    }

    public function test_data_de_nascimento_diferente_penaliza_e_igual_reforca(): void
    {
        $base = ['name' => null];
        $same = $this->scorer->score(
            $this->profile($base + ['secondary' => ['data_nascimento' => '1990 03 12']]),
            $this->profile($base + ['secondary' => ['data_nascimento' => '1990 03 12']])
        );
        $other = $this->scorer->score(
            $this->profile($base + ['secondary' => ['data_nascimento' => '1990 03 12']]),
            $this->profile($base + ['secondary' => ['data_nascimento' => '1985 01 01']])
        );

        $this->assertSame(80, $same['score']); // número 55 + campo igual 15 + município 5 + data 5
        $this->assertSame(55, $other['score']); // número 55 - penalização 10 + município 5 + data 5
    }

    public function test_tipos_diferentes_nunca_correspondem(): void
    {
        $this->assertNull($this->scorer->score($this->profile(), $this->profile(['type' => 2])));
    }

    public function test_data_do_achado_muito_anterior_a_perda_nao_soma_contexto(): void
    {
        $result = $this->scorer->score(
            $this->profile(['name' => null]),
            $this->profile(['name' => null, 'date' => '2026-11-01', 'municipality' => 9])
        );

        $this->assertFalse($result['breakdown']['date']);
        $this->assertSame(55, $result['score']);
    }
}
