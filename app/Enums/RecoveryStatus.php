<?php

namespace App\Enums;

/** Estado de um pedido de recuperação (independente do estado do documento). */
enum RecoveryStatus: string
{
    case Pendente = 'pendente';
    case EmAnalise = 'em_analise';
    case AguardaInformacao = 'aguarda_informacao';
    case Aprovado = 'aprovado';
    case Rejeitado = 'rejeitado';
    case Concluido = 'concluido';
    case Cancelado = 'cancelado';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pendente => [self::EmAnalise, self::Rejeitado, self::Cancelado],
            self::EmAnalise => [self::AguardaInformacao, self::Aprovado, self::Rejeitado, self::Cancelado],
            self::AguardaInformacao => [self::EmAnalise, self::Rejeitado, self::Cancelado],
            self::Aprovado => [self::Concluido, self::Rejeitado, self::Cancelado],
            self::Concluido, self::Rejeitado, self::Cancelado => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }

    /** Pedido ainda em curso (conta para o limite por utilizador e impede pedidos duplicados). */
    public function isOpen(): bool
    {
        return $this->allowedTransitions() !== [];
    }

    /** @return list<self> */
    public static function open(): array
    {
        return array_values(array_filter(self::cases(), fn (self $s) => $s->isOpen()));
    }
}
