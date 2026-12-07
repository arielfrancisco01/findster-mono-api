<?php

namespace App\Enums;

/**
 * Estado do ciclo de vida do registo. É independente do estado do OCR
 * e do estado de um pedido de recuperação.
 */
enum DocumentStatus: string
{
    case Pendente = 'pendente';
    case EmProcessamento = 'em_processamento';
    case EmVerificacao = 'em_verificacao';
    case Publicado = 'publicado';
    case ComCorrespondencia = 'com_correspondencia';
    case EmRecuperacao = 'em_recuperacao';
    case Devolvido = 'devolvido';
    case Encerrado = 'encerrado';
    case Rejeitado = 'rejeitado';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pendente => [self::EmProcessamento, self::EmVerificacao, self::Publicado, self::Encerrado],
            self::EmProcessamento => [self::Pendente, self::EmVerificacao, self::Publicado, self::Rejeitado],
            self::EmVerificacao => [self::Publicado, self::Rejeitado, self::Encerrado],
            self::Publicado => [self::EmVerificacao, self::ComCorrespondencia, self::EmRecuperacao, self::Encerrado],
            self::ComCorrespondencia => [self::Publicado, self::EmRecuperacao, self::Encerrado],
            self::EmRecuperacao => [self::Publicado, self::ComCorrespondencia, self::Devolvido, self::Encerrado],
            self::Devolvido, self::Encerrado, self::Rejeitado => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }

    public function isFinal(): bool
    {
        return $this->allowedTransitions() === [];
    }

    /** Estados em que o registo aparece na área pública. @return list<self> */
    public static function publiclyVisible(): array
    {
        return [self::Publicado, self::ComCorrespondencia, self::EmRecuperacao];
    }
}
