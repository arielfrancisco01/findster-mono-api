<?php

namespace App\Models;

use App\Enums\MatchClassification;
use App\Enums\MatchStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class DocumentMatch extends Model
{
    protected $fillable = [
        'lost_document_id', 'found_document_id', 'score', 'classification', 'status',
        'breakdown', 'notified_at', 'dismissed_at',
    ];

    protected static function booted(): void
    {
        static::creating(function (DocumentMatch $match) {
            $match->public_id ??= (string) Str::ulid();
        });
    }

    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'classification' => MatchClassification::class,
            'status' => MatchStatus::class,
            'breakdown' => 'array',
            'notified_at' => 'datetime',
            'dismissed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function lostDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'lost_document_id');
    }

    public function foundDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'found_document_id');
    }
}
