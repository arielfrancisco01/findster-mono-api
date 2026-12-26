<?php

namespace App\Http\Requests\Admin;

use App\Enums\Permission;
use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // só o perfil Administrador chega aqui (middleware)
    }

    public function rules(): array
    {
        return [
            'role' => ['sometimes', Rule::enum(UserRole::class)],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string', Rule::in(array_map(fn (Permission $p) => $p->value, Permission::cases()))],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'role.enum' => 'O perfil indicado não existe.',
            'permissions.*.in' => 'Uma das permissões indicadas não existe.',
        ];
    }
}
