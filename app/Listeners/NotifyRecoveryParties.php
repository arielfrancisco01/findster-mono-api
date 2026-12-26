<?php

namespace App\Listeners;

use App\Enums\NotificationType as Type;
use App\Enums\Permission;
use App\Enums\RecoveryEventType;
use App\Enums\RecoveryStatus;
use App\Events\RecoveryStatusChanged;
use App\Models\RecoveryRequest;
use App\Services\Notifications\Notifier;

/**
 * Cada mudança de estado de um pedido de recuperação avisa quem tem de saber:
 * o requerente (confirmação, pedido de informação, aprovação, rejeição, prazo, entrega), a equipa (pedido novo,
 * resposta do requerente, levantamento previsto) e quem achou o documento (devolvido).
 * O que o próprio requerente faz (por exemplo, cancelar) não o avisa a ele.
 */
class NotifyRecoveryParties
{
    public function __construct(private readonly Notifier $notifier) {}

    public function handle(RecoveryStatusChanged $event): void
    {
        $request = $event->request->loadMissing('claimant', 'foundDocument.user', 'reviewer');
        $code = ['code' => $request->public_code];

        // O que causou a mudança (o histórico já tem a entrada desta mudança).
        // A relação já vem ordenada por id (ascendente): reorder para ir buscar mesmo o mais recente.
        $last = $request->events()->reorder('id', 'desc')->first();
        $bySystem = $last?->user_id === null;

        match ($event->to) {
            RecoveryStatus::Pendente => $this->created($request, $code),
            RecoveryStatus::AguardaInformacao => $this->notifier->notify($request->claimant, Type::RecoveryInfoRequested, $code),
            RecoveryStatus::EmAnalise => $this->analysis($event, $request, $code),
            RecoveryStatus::Aprovado => $this->approved($request, $code),
            RecoveryStatus::Rejeitado => $this->notifier->notify(
                $request->claimant,
                $bySystem ? Type::RecoveryClosedDelivered : Type::RecoveryRejected,
                $code,
            ),
            RecoveryStatus::Cancelado => $last?->type === RecoveryEventType::Expirado
                ? $this->notifier->notify($request->claimant, Type::RecoveryExpired, $code)
                : null,
            RecoveryStatus::Concluido => $this->completed($request, $code),
        };
    }

    private function created(RecoveryRequest $request, array $code): void
    {
        $this->notifier->notify($request->claimant, Type::RecoverySubmitted, $code);
        $this->notifier->notify(
            $this->notifier->staffWith(Permission::ValidarPedidos)->reject(fn ($u) => $u->id === $request->claimant_id),
            Type::StaffRecoveryNew,
            $code,
        );
    }

    /** Em análise: só avisa a equipa se foi o requerente que respondeu ao pedido de informação. */
    private function analysis(RecoveryStatusChanged $event, RecoveryRequest $request, array $code): void
    {
        if ($event->from !== RecoveryStatus::AguardaInformacao) {
            return;
        }

        $recipients = $request->reviewer?->is_active
            ? collect([$request->reviewer])
            : $this->notifier->staffWith(Permission::ValidarPedidos);

        $this->notifier->notify($recipients->reject(fn ($u) => $u->id === $request->claimant_id), Type::StaffRecoveryInfoReceived, $code);
    }

    private function approved(RecoveryRequest $request, array $code): void
    {
        $this->notifier->notify($request->claimant, Type::RecoveryApproved, $code + ['date' => $request->collect_until?->format('d/m/Y')]);
        $this->notifier->notify(
            $this->notifier->staffWith(Permission::ConfirmarEntregas)->reject(fn ($u) => $u->id === $request->claimant_id),
            Type::StaffDeliveryPending,
            $code,
        );
    }

    private function completed(RecoveryRequest $request, array $code): void
    {
        $this->notifier->notify($request->claimant, Type::RecoveryCompleted, $code);
        $this->notifier->notify($request->foundDocument->user, Type::FoundReturned, ['code' => $request->foundDocument->public_code]);
    }
}
