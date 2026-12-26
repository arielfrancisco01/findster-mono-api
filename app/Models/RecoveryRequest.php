<?php

namespace App\Models;

use App\Enums\RecoveryStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RecoveryRequest extends Model
{
    protected $fillable = [
        'public_code', 'found_document_id', 'claimant_id', 'lost_document_id', 'reviewer_id', 'delivered_by_id',
        'collection_point_id', 'status', 'claimant_message', 'decision_note', 'collect_until',
        'reminder_sent_at', 'reviewed_at', 'approved_at', 'completed_at', 'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => RecoveryStatus::class,
            'claimant_message' => 'encrypted',
            'decision_note' => 'encrypted',
            'collect_until' => 'date:Y-m-d',
            'reminder_sent_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'approved_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** As rotas usam o código público (R-1001). */
    public function getRouteKeyName(): string
    {
        return 'public_code';
    }

    public function foundDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'found_document_id');
    }

    public function lostDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'lost_document_id');
    }

    public function claimant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'claimant_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function deliveredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivered_by_id');
    }

    public function collectionPoint(): BelongsTo
    {
        return $this->belongsTo(CollectionPoint::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(RecoveryAnswer::class)->orderBy('sort_order');
    }

    public function events(): HasMany
    {
        return $this->hasMany(RecoveryEvent::class)->orderBy('id');
    }
}
