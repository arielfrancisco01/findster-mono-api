<?php

namespace Tests\Unit;

use App\Support\NameSimilarity;
use PHPUnit\Framework\TestCase;

class NameSimilarityTest extends TestCase
{
    public function test_nomes_iguais_ignorando_ordem_acentos_e_particulas(): void
    {
        $this->assertSame(1.0, NameSimilarity::compare('Ana Bengui', 'ANA BENGUI'));
        $this->assertSame(1.0, NameSimilarity::compare('João da Silva', 'Silva Joao'));
    }

    public function test_nome_mais_completo_continua_a_corresponder(): void
    {
        $score = NameSimilarity::compare('Ana Bengui', 'Ana Maria Bengui Costa');

        $this->assertGreaterThanOrEqual(0.8, $score);
        $this->assertLessThan(1.0, $score);
    }

    public function test_tolera_erros_de_leitura_pequenos(): void
    {
        $this->assertGreaterThanOrEqual(0.8, NameSimilarity::compare('Ana Bengui', 'Anna Bengui'));
        $this->assertGreaterThanOrEqual(0.8, NameSimilarity::compare('Francisco Manuel', 'Francisco Manue1'));
    }

    public function test_uma_palavra_em_comum_nao_chega(): void
    {
        $this->assertSame(0.0, NameSimilarity::compare('Ana Bengui', 'Ana Silva'));
        $this->assertSame(0.0, NameSimilarity::compare('Ana', 'Ana')); // um nome de uma só palavra não identifica ninguém
    }

    public function test_nomes_diferentes_e_vazios(): void
    {
        $this->assertSame(0.0, NameSimilarity::compare('Ana Bengui', 'Pedro Quimbanda'));
        $this->assertSame(0.0, NameSimilarity::compare(null, 'Ana Bengui'));
        $this->assertSame(0.0, NameSimilarity::compare('', ''));
    }
}
