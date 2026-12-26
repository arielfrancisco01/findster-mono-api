<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CollectionPoint extends Model
{
    protected $fillable = ['name', 'address', 'municipality_id', 'opening_hours', 'phone', 'is_active'];

    /** Por omissão activo, também no objecto acabado de criar (a base de dados só aplica o valor ao gravar). */
    protected $attributes = [
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public function recoveryRequests(): HasMany
    {
        return $this->hasMany(RecoveryRequest::class);
    }
}
