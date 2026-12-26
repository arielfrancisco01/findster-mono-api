<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Correspondência vista pela equipa: inclui a pontuação e os sinais (o cidadão nunca os vê). @mixin \App\Models\DocumentMatch */
class AdminMatchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'lost_code' => $this->lostDocument->public_code,
            'found_code' => $this->foundDocument->public_code,
            'document_type' => $this->foundDocument->type?->name,
            'classification' => $this->classification->value,
            'score' => $this->score,
            'status' => $this->status->value,
            'signals' => $this->breakdown,
            'notified_at' => $this->notified_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
