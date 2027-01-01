<?php

namespace App\Http\Requests\Profile;

use App\Rules\AngolanPhone;
use App\Rules\PersonName;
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
            'name' => ['required', 'string', 'min:3', 'max:120', new PersonName],
            'phone' => ['nullable', 'string', new AngolanPhone],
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
