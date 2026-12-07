<?php

namespace App\Http\Requests\Documents;

use Illuminate\Foundation\Http\FormRequest;

class RunOcrRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['consent' => ['accepted']];
    }

    public function messages(): array
    {
        return ['consent.accepted' => 'Autorize o processamento da fotografia para o reconhecimento automático.'];
    }
}
