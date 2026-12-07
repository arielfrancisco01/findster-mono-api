<?php

namespace Tests\Unit;

use App\Support\NameMasker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NameMaskerTest extends TestCase
{
    public static function names(): array
    {
        return [
            'nome e apelido' => ['Ariel Francisco', 'Ari*** Fra***'],
            'nomes intermédios omitidos' => ['Ana Maria da Silva', 'A*** Sil***'],
            'nome curto' => ['Ana Bengui', 'A*** Ben***'],
            'apelido com 2 letras' => ['Rui Sá', 'R*** S***'],
            'acentos' => ['João Pedro Miguel', 'Joã*** Mig***'],
            'nome único' => ['Ariel', 'Ari***'],
            'duas letras' => ['Xi', 'X***'],
            'uma letra' => ['X', '***'],
            'mantém as minúsculas' => ['  ana   bengui ', 'a*** ben***'],
            'sempre três asteriscos' => ['Francisco Nzuzi Mukendi', 'Fra*** Muk***'],
            'vazio' => ['   ', null],
        ];
    }

    #[DataProvider('names')]
    public function test_mascara_o_nome(string $input, ?string $expected): void
    {
        $this->assertSame($expected, NameMasker::mask($input));
    }

    public function test_nulo_devolve_nulo(): void
    {
        $this->assertNull(NameMasker::mask(null));
    }
}
