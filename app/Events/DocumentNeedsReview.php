<?php

namespace App\Events;

use App\Models\Document;

/** Lançado quando um achado fica em «em_verificacao» e precisa de ser revisto pela equipa. */
class DocumentNeedsReview
{
    public function __construct(public readonly Document $document) {}
}
