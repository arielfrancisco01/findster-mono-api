<?php

namespace App\Events;

use App\Enums\RecoveryStatus;
use App\Models\RecoveryRequest;

/**
 * Lançado em cada mudança de estado de um pedido de recuperação (incluindo a criação, com $from = null).
 * A Fase 9 liga aqui as notificações internas e por email.
 */
class RecoveryStatusChanged
{
    public function __construct(
        public readonly RecoveryRequest $request,
        public readonly ?RecoveryStatus $from,
        public readonly RecoveryStatus $to,
    ) {}
}
