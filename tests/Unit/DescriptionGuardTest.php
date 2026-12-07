<?php

namespace Tests\Unit;

use App\Support\DescriptionGuard;
use PHPUnit\Framework\TestCase;

class DescriptionGuardTest extends TestCase
{
    private function fields(): array
    {
        return [
            (object) ['key' => 'nome', 'value' => 'João Bengui'],
            (object) ['key' => 'numero', 'value' => '005123456LA041'],
            (object) ['key' => 'entidade_emissora', 'value' => 'Ministério do Interior'],
        ];
    }

    public function test_descricao_normal_e_aceite(): void
    {
        $this->assertFalse(DescriptionGuard::containsPersonalData('Documento dentro de uma carteira vermelha', $this->fields()));
        $this->assertFalse(DescriptionGuard::containsPersonalData('Havia uma nota de 5000 kwanzas e 2 cartões', $this->fields()));
        $this->assertFalse(DescriptionGuard::containsPersonalData('Documento emitido pelo ministério', $this->fields()));
        $this->assertFalse(DescriptionGuard::containsPersonalData(null, $this->fields()));
    }

    public function test_detecta_o_nome_do_titular(): void
    {
        $this->assertTrue(DescriptionGuard::containsPersonalData('Carteira do senhor Bengui', $this->fields()));
        $this->assertTrue(DescriptionGuard::containsPersonalData('Pertence ao joao', $this->fields()));
    }

    public function test_particulas_do_nome_nao_contam(): void
    {
        $fields = [(object) ['key' => 'nome', 'value' => 'Maria da Silva']];

        $this->assertFalse(DescriptionGuard::containsPersonalData('Carteira da amiga', $fields));
    }

    public function test_detecta_o_numero_do_documento(): void
    {
        $this->assertTrue(DescriptionGuard::containsPersonalData('O número é 005123456LA041', $this->fields()));
        $this->assertTrue(DescriptionGuard::containsPersonalData('numero 005 123 456 la 041', $this->fields()));
    }

    public function test_detecta_telefones_e_emails(): void
    {
        $this->assertTrue(DescriptionGuard::containsPersonalData('Ligar para 923 111 222', []));
        $this->assertTrue(DescriptionGuard::containsPersonalData('Contacto +244 923-111-222', []));
        $this->assertTrue(DescriptionGuard::containsPersonalData('escreva para ana@example.ao', []));
    }
}
