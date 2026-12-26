<?php

namespace App\Listeners;

use App\Enums\NotificationType;
use App\Events\DocumentMatched;
use App\Services\Notifications\Notifier;

/** Uma correspondência provável ou forte avisa o dono do perdido (e só ele: quem achou o documento não é avisado). */
class NotifyMatchOwner
{
    public function __construct(private readonly Notifier $notifier) {}

    public function handle(DocumentMatched $event): void
    {
        $match = $event->match->loadMissing('lostDocument.user', 'foundDocument');

        $this->notifier->notify($match->lostDocument->user, NotificationType::MatchFound, [
            'lost_code' => $match->lostDocument->public_code,
            'found_code' => $match->foundDocument->public_code,
        ]);
    }
}
