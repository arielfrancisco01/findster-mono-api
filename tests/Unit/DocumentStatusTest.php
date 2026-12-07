<?php

namespace Tests\Unit;

use App\Enums\DocumentStatus;
use PHPUnit\Framework\TestCase;

class DocumentStatusTest extends TestCase
{
    public function test_transicoes_permitidas(): void
    {
        $this->assertTrue(DocumentStatus::Pendente->canTransitionTo(DocumentStatus::Publicado));
        $this->assertTrue(DocumentStatus::EmVerificacao->canTransitionTo(DocumentStatus::Publicado));
        $this->assertTrue(DocumentStatus::EmRecuperacao->canTransitionTo(DocumentStatus::Devolvido));
    }

    public function test_transicoes_proibidas(): void
    {
        $this->assertFalse(DocumentStatus::Publicado->canTransitionTo(DocumentStatus::Devolvido));
        $this->assertFalse(DocumentStatus::Pendente->canTransitionTo(DocumentStatus::Devolvido));
        $this->assertFalse(DocumentStatus::Publicado->canTransitionTo(DocumentStatus::Publicado));
    }

    public function test_estados_finais_nao_tem_saida(): void
    {
        foreach ([DocumentStatus::Devolvido, DocumentStatus::Encerrado, DocumentStatus::Rejeitado] as $status) {
            $this->assertTrue($status->isFinal());
            $this->assertSame([], $status->allowedTransitions());
        }

        $this->assertFalse(DocumentStatus::Publicado->isFinal());
    }

    public function test_visibilidade_publica(): void
    {
        $visible = DocumentStatus::publiclyVisible();

        $this->assertContains(DocumentStatus::Publicado, $visible);
        $this->assertNotContains(DocumentStatus::EmVerificacao, $visible);
        $this->assertNotContains(DocumentStatus::Devolvido, $visible);
    }
}
