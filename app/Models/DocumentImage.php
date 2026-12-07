<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentImage extends Model
{
    protected $fillable = ['document_id', 'variant', 'disk', 'path', 'mime', 'size_bytes', 'sha256'];

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
