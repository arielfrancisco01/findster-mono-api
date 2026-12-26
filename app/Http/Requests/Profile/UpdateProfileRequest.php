<?php

namespace App\Http\Requests\Profile;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    // Remove espaços do telefone antes de validar: "+244 923 111 222" -> "+244923111222".
    protected function prepareForValidation(): void
    {
        if ($this->filled('phone')) {
            $this->merge(['phone' => preg_replace('/\s+/', '', (string) $this->input('phone'))]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'phone' => ['nullable', 'string', 'regex:/^(\+244|00244)?9\d{8}$/'],
            'notify_by_email' => ['sometimes', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'nome', 'phone' => 'telefone', 'notify_by_email' => 'emails'];
    }

    public function messages(): array
    {
        return [
            'phone.regex' => 'Indique um número angolano válido, por exemplo +244 923 111 222.',
        ];
    }
}
