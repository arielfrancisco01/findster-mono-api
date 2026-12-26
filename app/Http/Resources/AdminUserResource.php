<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class AdminUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'role' => $this->role->value,
            'permissions' => $this->permissions ?? [],
            'is_active' => $this->is_active,
            'documents_count' => $this->documents_count ?? null,
            'recovery_requests_count' => $this->recovery_requests_count ?? null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
