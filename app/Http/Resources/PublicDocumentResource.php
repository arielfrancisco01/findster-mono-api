<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Vista pública: apenas o mínimo necessário para ajudar a identificar o documento.
 * Nunca inclui número, filiação, datas de nascimento, contactos, nem o utilizador.
 * A descrição é pública e é verificada na submissão (DescriptionGuard).
 *
 * @mixin \App\Models\Document
 */
class PublicDocumentResource extends JsonResource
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
            'landmark' => $this->landmark,
            'description' => $this->description,
            'masked_name' => $this->maskedName(),
            // Imagem derivada (dados ocultados e restante pixelado), servida pelo backend. Null se não existir.
            'public_image_url' => $this->publicImage
                ? url("/api/v1/public/found/{$this->public_code}/image")
                : null,
        ];
    }
}
