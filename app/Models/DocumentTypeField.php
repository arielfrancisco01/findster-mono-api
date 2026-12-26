<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentTypeField extends Model
{
    protected $fillable = [
        'document_type_id', 'key', 'label', 'kind',
        'is_required', 'is_identifier', 'is_sensitive', 'sort_order',
        'ocr_labels', 'ocr_pattern', 'ocr_max_lines',
        'value_pattern', 'value_example', 'value_hint',
    ];

    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'is_identifier' => 'boolean',
            'is_sensitive' => 'boolean',
            'ocr_labels' => 'array',
        ];
    }
}
