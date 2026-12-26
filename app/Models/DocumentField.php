<?php

namespace App\Models;

use App\Enums\FieldSource;
use App\Support\BlindIndex;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentField extends Model
{
    /** Chave do campo que contém o nome do titular (usada no mascaramento público). */
    public const NAME_KEY = 'nome';

    protected $fillable = ['document_id', 'key', 'value', 'source', 'confidence', 'confirmed_at'];

    protected static function booted(): void
    {
        // Mantém o índice cego sempre em sintonia com o valor (só para campos identificadores).
        static::saving(function (DocumentField $field) {
            $field->value_blind_index = $field->isIdentifier() ? BlindIndex::forIdentifier($field->value) : null;
        });
    }

    /** O campo é um identificador (ex.: número do documento) no tipo de documento do registo? */
    private function isIdentifier(): bool
    {
        return DocumentTypeField::query()
            ->whereIn('document_type_id', Document::query()->select('document_type_id')->whereKey($this->document_id))
            ->where('key', $this->key)
            ->where('is_identifier', true)
            ->exists();
    }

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
