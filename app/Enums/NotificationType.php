<?php

namespace App\Enums;

/** Tipos de notificação. Os de equipa (staff_*) só são internos; os dos cidadãos também vão por email. */
enum NotificationType: string
{
    // Cidadãos
    case MatchFound = 'match_found';
    case RecoverySubmitted = 'recovery_submitted';
    case RecoveryInfoRequested = 'recovery_info_requested';
    case RecoveryApproved = 'recovery_approved';
    case RecoveryRejected = 'recovery_rejected';
    case RecoveryExpired = 'recovery_expired';
    case RecoveryClosedDelivered = 'recovery_closed_delivered';
    case RecoveryCompleted = 'recovery_completed';
    case FoundReturned = 'found_returned';
    case CollectReminder = 'collect_reminder';
    case DocumentPublished = 'document_published';
    case DocumentRejected = 'document_rejected';

    // Equipa
    case StaffRecoveryNew = 'staff_recovery_new';
    case StaffRecoveryInfoReceived = 'staff_recovery_info_received';
    case StaffDocumentNeedsReview = 'staff_document_needs_review';
    case StaffDeliveryPending = 'staff_delivery_pending';

    /** Se, além de aparecer na plataforma, vai por email (a quem não o desligou). */
    public function sendsEmail(): bool
    {
        return ! str_starts_with($this->value, 'staff_');
    }
}
