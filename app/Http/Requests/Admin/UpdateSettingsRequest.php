<?php

namespace App\Http\Requests\Admin;

use App\Support\Settings;
use Illuminate\Foundation\Http\FormRequest;

/** Os limites de cada valor e as regras entre eles são validados por {@see Settings}. */
class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // só o Administrador chega aqui (middleware)
    }

    public function rules(): array
    {
        return ['values' => ['required', 'array', 'min:1']];
    }

    public function messages(): array
    {
        return ['values.required' => 'Indique as definições a alterar.', 'values.min' => 'Indique as definições a alterar.'];
    }
}
