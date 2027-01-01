<?php

namespace App\Models;

use App\Enums\DocumentKind;
use App\Enums\DocumentStatus;
use App\Exceptions\ApiException;
use App\Support\ActivityLogger;
use App\Support\NameMasker;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Document extends Model
{
    protected $fillable = [
        'public_code', 'kind', 'user_id', 'document_type_id', 'status', 'event_date',
        'municipality_id', 'neighbourhood', 'landmark', 'description', 'submitted_at', 'published_at',
        'review_note', 'reviewed_by_id', 'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'kind' => DocumentKind::class,
            'status' => DocumentStatus::class,
            'event_date' => 'date:Y-m-d',
            'submitted_at' => 'datetime',
            'published_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'review_note' => 'encrypted',
        ];
    }

    /** As rotas usam o código público (P-1001) em vez do id numérico. */
    public function getRouteKeyName(): string
    {
        return 'public_code';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class, 'document_type_id');
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public function fields(): HasMany
    {
        return $this->hasMany(DocumentField::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(DocumentImage::class);
    }

    /** Quem da equipa aprovou ou rejeitou o registo. */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_id');
    }

    /** Correspondências em que este registo é o perdido. */
    public function lostMatches(): HasMany
    {
        return $this->hasMany(DocumentMatch::class, 'lost_document_id');
    }

    public function originalImage(): HasOne
    {
        return $this->hasOne(DocumentImage::class)->where('variant', 'original');
    }

    /** Versão pública da fotografia: dados ocultados e restante imagem pixelada. */
    public function publicImage(): HasOne
    {
        return $this->hasOne(DocumentImage::class)->where('variant', 'public');
    }

    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->whereIn('status', array_map(fn (DocumentStatus $s) => $s->value, DocumentStatus::publiclyVisible()));
    }

    /** Só é possível editar, anexar imagens ou eliminar enquanto o registo é um rascunho. */
    /** O número do documento (campo identificador do tipo), se já foi preenchido. */
    public function identifier(): ?string
    {
        $this->loadMissing('type.fields', 'fields');
        $key = $this->type?->fields->firstWhere('is_identifier', true)?->key;

        return $key ? $this->fields->firstWhere('key', $key)?->value : null;
    }

    public function isEditable(): bool
    {
        return $this->status === DocumentStatus::Pendente;
    }

    public function maskedName(): ?string
    {
        $name = $this->fields->firstWhere('key', DocumentField::NAME_KEY)?->value;

        return NameMasker::mask($name);
    }

    public function transitionTo(DocumentStatus $to): void
    {
        $from = $this->status;

        if (! $from->canTransitionTo($to)) {
            throw ApiException::conflict("Não é possível alterar o estado do registo de «{$from->value}» para «{$to->value}».");
        }

        $this->status = $to;

        if ($to === DocumentStatus::Publicado && $this->published_at === null) {
            $this->published_at = now();
        }

        $this->save();

        ActivityLogger::log('document.status_changed', $this, ['from' => $from->value, 'to' => $to->value]);
    }
}
