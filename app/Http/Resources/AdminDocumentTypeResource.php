<?php

namespace App\Http\Resources;

use App\Models\DocumentType;
use App\Support\DocumentNumber;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DocumentType */
class AdminDocumentTypeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $format = DocumentNumber::format($this->resource);

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'is_active' => $this->is_active,
            // Só os tipos com marcadores configurados são reconhecidos pelo OCR; os outros registam-se à mão.
            'supported_by_ocr' => array_key_exists($this->slug, config('ocr_types.types', [])),
            'number_format' => ['pattern' => $format['pattern'], 'example' => $format['example'], 'hint' => $format['hint']],
            'fields' => $this->fields->pluck('key')->all(),
            'questions_count' => $this->questions_count ?? null,
            'documents_count' => $this->documents_count ?? null,
        ];
    }
}
