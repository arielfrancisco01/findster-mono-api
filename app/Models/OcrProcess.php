<?php

namespace App\Models;

use App\Enums\OcrStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OcrProcess extends Model
{
    protected $fillable = [
        'document_id', 'status', 'engine', 'image_sha256', 'average_confidence', 'duration_ms',
        'warnings', 'result', 'error_message', 'attempts', 'consented_at', 'started_at', 'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => OcrStatus::class,
            'average_confidence' => 'decimal:3',
            'warnings' => 'array',
            // O texto lido contém dados pessoais: fica cifrado na base de dados.
            'result' => 'encrypted:array',
            'consented_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
