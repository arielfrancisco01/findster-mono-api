<?php

namespace App\Listeners;

use App\Enums\NotificationType;
use App\Enums\Permission;
use App\Events\DocumentNeedsReview;
use App\Services\Notifications\Notifier;

/** Avisa a equipa que analisa documentos de que há um achado à espera. */
class NotifyStaffOfReviewQueue
{
    public function __construct(private readonly Notifier $notifier) {}

    public function handle(DocumentNeedsReview $event): void
    {
        $this->notifier->notify(
            $this->notifier->staffWith(Permission::AnalisarDocumentos)->reject(fn ($u) => $u->id === $event->document->user_id),
            NotificationType::StaffDocumentNeedsReview,
            ['code' => $event->document->public_code],
        );
    }
}
