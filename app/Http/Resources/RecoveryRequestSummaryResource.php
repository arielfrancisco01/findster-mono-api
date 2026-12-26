<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Linha da lista da equipa (sem respostas nem dados do documento). @mixin \App\Models\RecoveryRequest */
class RecoveryRequestSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->public_code,
            'status' => $this->status->value,
            'found_code' => $this->foundDocument->public_code,
            'document_type' => $this->foundDocument->type?->name,
            'claimant_name' => $this->claimant->name,
            'reviewer_name' => $this->reviewer?->name,
            'collection_point' => $this->collectionPoint?->name,
            'collect_until' => $this->collect_until?->toDateString(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
