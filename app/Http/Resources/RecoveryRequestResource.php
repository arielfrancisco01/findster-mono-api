<?php

namespace App\Http\Resources;

use App\Enums\RecoveryStatus;
use App\Models\RecoveryRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Pedido visto pelo REQUERENTE. Do achado só mostra a vista pública (nome mascarado, imagem tapada);
 * nunca os valores reais, que é o que as perguntas de verificação protegem.
 *
 * @mixin RecoveryRequest
 */
class RecoveryRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $showNote = in_array($this->status, [RecoveryStatus::AguardaInformacao, RecoveryStatus::Rejeitado, RecoveryStatus::Aprovado], true);

        return [
            'code' => $this->public_code,
            'status' => $this->status->value,
            'found' => (new PublicDocumentResource($this->foundDocument))->resolve(),
            'lost_document_code' => $this->lostDocument?->public_code,
            'message' => $this->claimant_message,
            'answers' => $this->answers->map(fn ($a) => ['question' => $a->question, 'answer' => $a->answer])->values()->all(),
            // Motivo da rejeição, pedido de informação ou instruções de levantamento.
            'note' => $showNote ? $this->decision_note : null,
            'collection_point' => $this->collectionPoint && in_array($this->status, [RecoveryStatus::Aprovado, RecoveryStatus::Concluido], true)
                ? (new CollectionPointResource($this->collectionPoint))->resolve()
                : null,
            'collect_until' => $this->status === RecoveryStatus::Aprovado ? $this->collect_until?->toDateString() : null,
            'history' => $this->events->map(fn ($e) => [
                'type' => $e->type->value,
                'status' => $e->to_status?->value,
                'note' => $e->note,
                // Não se revela o nome de quem da equipa tratou do pedido.
                'by' => $e->user_id === null ? 'sistema' : ($e->user_id === $this->claimant_id ? 'requerente' : 'equipa'),
                'at' => $e->created_at?->toIso8601String(),
            ])->values()->all(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
