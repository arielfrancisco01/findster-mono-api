<?php

namespace App\Http\Resources;

use App\Models\DocumentTypeQuestion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DocumentTypeQuestion */
class AdminQuestionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'document_type_id' => $this->document_type_id,
            'question' => $this->question,
            'sort_order' => $this->sort_order,
            'is_active' => $this->is_active,
        ];
    }
}
