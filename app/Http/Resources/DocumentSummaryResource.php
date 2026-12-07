<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Vista resumida para listas do próprio utilizador. Não inclui valores de campos.
 *
 * @mixin \App\Models\Document
 */
class DocumentSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->public_code,
            'kind' => $this->kind->value,
            'status' => $this->status->value,
            'type' => $this->type ? ['slug' => $this->type->slug, 'name' => $this->type->name] : null,
            'event_date' => $this->event_date?->toDateString(),
            'municipality' => $this->municipality?->name,
            'neighbourhood' => $this->neighbourhood,
            'masked_name' => $this->maskedName(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
