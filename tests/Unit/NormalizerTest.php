<?php

namespace Tests\Unit;

use App\Support\Normalizer;
use PHPUnit\Framework\TestCase;

class NormalizerTest extends TestCase
{
    public function test_identificador_ignora_espacos_hifens_e_maiusculas(): void
    {
        $this->assertSame('005123456LA041', Normalizer::identifier('005123456 la-041'));
        $this->assertSame('005123456LA041', Normalizer::identifier(' 005.123.456/LA041 '));
        $this->assertSame('', Normalizer::identifier(null));
    }

    public function test_texto_ignora_acentos_e_pontuacao(): void
    {
        $this->assertSame('joao pedro da silva', Normalizer::text('  João,  Pedro  da-Silva '));
        $this->assertSame('1990 03 12', Normalizer::text('1990-03-12'));
    }

    public function test_palavras_do_nome_sem_particulas_nem_letras_soltas(): void
    {
        $this->assertSame(['ana', 'maria', 'silva'], Normalizer::nameTokens('Ana Maria da Silva'));
        $this->assertSame(['joao', 'costa'], Normalizer::nameTokens('João E. dos Costa'));
        $this->assertSame([], Normalizer::nameTokens(null));
    }
}
