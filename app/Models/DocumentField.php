<?php

namespace App\Models;

use App\Enums\FieldSource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentField extends Model
{
    /** Chave do campo que contém o nome do titular (usada no mascaramento público). */
    public const NAME_KEY = 'nome';

    protected $fillable = ['document_id', 'key', 'value', 'source', 'confidence', 'confirmed_at'];

    protected function casts(): array
    {
        return [
            'value' => 'encrypted',
            'source' => FieldSource::class,
            'confidence' => 'decimal:3',
            'confirmed_at' => 'datetime',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
