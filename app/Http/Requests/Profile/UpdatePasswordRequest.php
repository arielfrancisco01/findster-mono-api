<?php

namespace App\Http\Requests\Profile;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class UpdatePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::min(8)->letters()->numbers()],
        ];
    }

    public function attributes(): array
    {
        return [
            'current_password' => 'palavra-passe actual',
            'password' => 'nova palavra-passe',
        ];
    }

    public function messages(): array
    {
        return [
            'current_password.current_password' => 'A palavra-passe actual está incorrecta.',
            'password.different' => 'A nova palavra-passe tem de ser diferente da actual.',
        ];
    }
}
