<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DocumentType extends Model
{
    protected $fillable = ['slug', 'name', 'is_active', 'sort_order', 'ocr_keywords'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'ocr_keywords' => 'array',
        ];
    }

    public function fields(): HasMany
    {
        return $this->hasMany(DocumentTypeField::class)->orderBy('sort_order');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(DocumentTypeQuestion::class)->orderBy('sort_order');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }
}
