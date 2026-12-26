<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailDelivery extends Model
{
    public const PENDING = 'pendente';

    public const SENT = 'enviado';

    public const FAILED = 'falhado';

    public const CANCELLED = 'cancelado';

    protected $fillable = [
        'user_id', 'type', 'subject', 'body', 'action_url', 'status', 'attempts', 'last_error', 'next_attempt_at', 'sent_at',
    ];

    protected function casts(): array
    {
        return ['next_attempt_at' => 'datetime', 'sent_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
