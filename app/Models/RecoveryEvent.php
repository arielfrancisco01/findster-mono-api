<?php

namespace App\Models;

use App\Enums\RecoveryEventType;
use App\Enums\RecoveryStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecoveryEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['recovery_request_id', 'user_id', 'type', 'from_status', 'to_status', 'note'];

    protected function casts(): array
    {
        return [
            'type' => RecoveryEventType::class,
            'from_status' => RecoveryStatus::class,
            'to_status' => RecoveryStatus::class,
            'note' => 'encrypted',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
