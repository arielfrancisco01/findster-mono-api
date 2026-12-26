<?php

namespace App\Http\Resources;

use App\Enums\DocumentStatus;
use App\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Vista completa, só para o dono do registo e para a equipa. Inclui os valores dos campos.
 *
 * @mixin Document
 */
class DocumentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $labels = $this->type?->fields->pluck('label', 'key') ?? collect();

        return [
            'code' => $this->public_code,
            'kind' => $this->kind->value,
            'status' => $this->status->value,
            'type' => $this->type ? ['id' => $this->type->id, 'slug' => $this->type->slug, 'name' => $this->type->name] : null,
            'event_date' => $this->event_date?->toDateString(),
            'municipality' => $this->municipality ? ['id' => $this->municipality->id, 'name' => $this->municipality->name] : null,
            'neighbourhood' => $this->neighbourhood,
            'landmark' => $this->landmark,
            'description' => $this->description,
            'fields' => $this->fields->map(fn ($f) => [
                'key' => $f->key,
                'label' => $labels[$f->key] ?? $f->key,
                'value' => $f->value,
                'source' => $f->source->value,
                'confidence' => $f->confidence !== null ? (float) $f->confidence : null,
                'confirmed' => $f->confirmed_at !== null,
            ])->values()->all(),
            'masked_name' => $this->maskedName(),
            'has_image' => $this->originalImage !== null,
            // Motivo da rejeição, só quando o registo foi rejeitado pela equipa.
            'review_note' => $this->status === DocumentStatus::Rejeitado ? $this->review_note : null,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'published_at' => $this->published_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
