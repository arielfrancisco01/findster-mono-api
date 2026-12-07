<?php

namespace App\Http\Requests\Documents;

use Illuminate\Foundation\Http\FormRequest;

class SubmitDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['truthful' => ['accepted']];
    }

    public function messages(): array
    {
        return ['truthful.accepted' => 'Confirme que os dados fornecidos são verdadeiros.'];
    }
}
