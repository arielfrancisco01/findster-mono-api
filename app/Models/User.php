<?php

namespace App\Models;

use App\Enums\Permission;
use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name', 'email', 'password', 'phone', 'role', 'permissions', 'is_active', 'notify_by_email', 'terms_accepted_at',
    ];

    protected $hidden = ['password', 'remember_token'];

    /** Valores por omissão também em utilizadores acabados de criar (a base de dados só os aplica ao gravar). */
    protected $attributes = [
        'is_active' => true,
        'notify_by_email' => true,
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'permissions' => 'array',
            'is_active' => 'boolean',
            'notify_by_email' => 'boolean',
        ];
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function recoveryRequests(): HasMany
    {
        return $this->hasMany(RecoveryRequest::class, 'claimant_id');
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Administrador;
    }

    public function hasPermission(Permission $permission): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        return $this->role === UserRole::Operador
            && in_array($permission->value, $this->permissions ?? [], true);
    }
}
