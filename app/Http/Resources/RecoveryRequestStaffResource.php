<?php

namespace App\Http\Resources;

use App\Models\DocumentMatch;
use App\Models\RecoveryRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Pedido visto pela EQUIPA (permissão validar_pedidos): inclui as respostas e os dados reais do achado,
 * para os comparar. Cada abertura fica registada na actividade.
 *
 * @mixin RecoveryRequest
 */
class RecoveryRequestStaffResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $match = $this->lost_document_id
            ? DocumentMatch::query()
                ->where('lost_document_id', $this->lost_document_id)
                ->where('found_document_id', $this->found_document_id)
                ->first()
            : null;

        return [
            'code' => $this->public_code,
            'status' => $this->status->value,
            'claimant' => ['name' => $this->claimant->name, 'email' => $this->claimant->email, 'phone' => $this->claimant->phone],
            'claimant_message' => $this->claimant_message,
            'found_document' => (new DocumentResource($this->foundDocument))->resolve(),
            'lost_document' => $this->lostDocument ? [
                'code' => $this->lostDocument->public_code,
                'match_classification' => $match?->classification->value,
                'match_score' => $match?->score,
            ] : null,
            'answers' => $this->answers->map(fn ($a) => ['question' => $a->question, 'answer' => $a->answer])->values()->all(),
            'reviewer_name' => $this->reviewer?->name,
            'decision_note' => $this->decision_note,
            'collection_point' => $this->collectionPoint ? (new CollectionPointResource($this->collectionPoint))->resolve() : null,
            'collect_until' => $this->collect_until?->toDateString(),
            'history' => $this->events->map(fn ($e) => [
                'type' => $e->type->value,
                'from' => $e->from_status?->value,
                'to' => $e->to_status?->value,
                'note' => $e->note,
                'by' => $e->user ? ['name' => $e->user->name, 'role' => $e->user->role->value] : null,
                'at' => $e->created_at?->toIso8601String(),
            ])->values()->all(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
