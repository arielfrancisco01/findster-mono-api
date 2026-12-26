<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Linha da lista de documentos da equipa (sem valores dos campos). @mixin \App\Models\Document */
class AdminDocumentSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->public_code,
            'kind' => $this->kind->value,
            'status' => $this->status->value,
            'type' => $this->type?->name,
            'owner_name' => $this->user?->name,
            'municipality' => $this->municipality?->name,
            'has_public_image' => $this->publicImage !== null,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
