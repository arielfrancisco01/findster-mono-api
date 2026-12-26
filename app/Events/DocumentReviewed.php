<?php

namespace App\Events;

use App\Models\Document;

/**
 * Lançado quando a equipa aprova ou rejeita um achado em verificação ($approved).
 * A Fase 9 liga aqui o aviso ao dono do registo.
 */
class DocumentReviewed
{
    public function __construct(public readonly Document $document, public readonly bool $approved) {}
}
