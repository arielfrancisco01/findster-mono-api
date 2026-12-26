<?php

namespace App\Events;

use App\Models\DocumentMatch;

/**
 * Lançado quando surge uma correspondência nova (ou mais forte). A Fase 9 liga aqui as
 * notificações internas e por email; por agora o dono vê-a em GET /api/v1/me/matches.
 */
class DocumentMatched
{
    public function __construct(public readonly DocumentMatch $match) {}
}
