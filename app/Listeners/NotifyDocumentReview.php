<?php

namespace App\Listeners;

use App\Enums\NotificationType;
use App\Events\DocumentReviewed;
use App\Services\Notifications\Notifier;

/** A equipa aprovou ou rejeitou um achado: avisa quem o registou (o motivo só se vê dentro da plataforma). */
class NotifyDocumentReview
{
    public function __construct(private readonly Notifier $notifier) {}

    public function handle(DocumentReviewed $event): void
    {
        $document = $event->document->loadMissing('user');

        $this->notifier->notify(
            $document->user,
            $event->approved ? NotificationType::DocumentPublished : NotificationType::DocumentRejected,
            ['code' => $document->public_code],
        );
    }
}
