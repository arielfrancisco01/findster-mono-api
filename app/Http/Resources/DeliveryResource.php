<?php

namespace App\Http\Resources;

use App\Models\RecoveryRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Vista mínima para o balcão de entrega (permissão confirmar_entregas): quem vem levantar e que documento é.
 * Sem respostas de verificação nem valores do documento.
 *
 * @mixin RecoveryRequest
 */
class DeliveryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->public_code,
            'status' => $this->status->value,
            'claimant_name' => $this->claimant->name,
            'found_code' => $this->foundDocument->public_code,
            'document_type' => $this->foundDocument->type?->name,
            'masked_name' => $this->foundDocument->maskedName(),
            'collection_point' => $this->collectionPoint ? (new CollectionPointResource($this->collectionPoint))->resolve() : null,
            'collect_until' => $this->collect_until?->toDateString(),
        ];
    }
}
