<?php

namespace App\Http\Resources;

use App\Models\DocumentType;
use App\Models\OcrProcess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resultado do OCR para o dono do registo. Não inclui o texto completo nem as caixas das palavras,
 * apenas os campos sugeridos, os avisos e o estado.
 *
 * @mixin OcrProcess
 */
class OcrProcessResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $result = $this->result ?? [];
        $threshold = (float) config('ocr.min_confidence');
        $suggestedType = ($id = $result['suggested_type_id'] ?? null) ? DocumentType::find($id) : null;

        return [
            'status' => $this->status->value,
            'engine' => $this->engine,
            'average_confidence' => $this->average_confidence !== null ? (float) $this->average_confidence : null,
            'duration_ms' => $this->duration_ms,
            'warnings' => $this->warnings ?? [],
            // Resultado do 1.º andar: confirmado | sugerido | tipo_diferente | tipo_nao_confirmado | varios_documentos | tipo_nao_reconhecido.
            // Só há sugestões de campos quando o tipo foi confirmado ou sugerido.
            'type_status' => $result['type_status'] ?? null,
            'rotation' => (int) ($result['rotation'] ?? 0),
            'candidates' => DocumentType::query()->whereIn('id', $result['candidate_type_ids'] ?? [])->get()
                ->map(fn ($t) => ['id' => $t->id, 'slug' => $t->slug, 'name' => $t->name])->values()->all(),
            'error' => $this->error_message,
            'suggested_type' => $suggestedType
                ? ['id' => $suggestedType->id, 'slug' => $suggestedType->slug, 'name' => $suggestedType->name]
                : null,
            'suggestions' => collect($result['suggestions'] ?? [])
                ->map(fn ($s, $key) => [
                    'key' => $key,
                    'label' => $s['label'],
                    'value' => $s['value'],
                    'confidence' => $s['confidence'],
                    'low_confidence' => $s['confidence'] < $threshold,
                ])
                ->values()
                ->all(),
            'finished_at' => $this->finished_at?->toIso8601String(),
        ];
    }
}
