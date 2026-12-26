<?php

namespace App\Http\Resources;

use App\Models\DocumentMatch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Correspondência vista pelo dono do perdido. Mostra apenas a classe e a vista PÚBLICA do achado
 * (nome mascarado, local, data). Nunca inclui a pontuação, os sinais usados, números nem o nome completo:
 * isso permitiria usar a plataforma para confirmar se um número de documento foi encontrado.
 *
 * @mixin DocumentMatch
 */
class MatchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'classification' => $this->classification->value,
            'status' => $this->status->value,
            'lost_document_code' => $this->lostDocument->public_code,
            'found' => (new PublicDocumentResource($this->foundDocument))->resolve(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
