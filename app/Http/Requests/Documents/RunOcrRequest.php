<?php

namespace App\Http\Requests\Documents;

use Illuminate\Foundation\Http\FormRequest;

class RunOcrRequest extends FormRequest
{
    public function authorize(): bool
    {
        $document = $this->route('document');

        // A permissão é verificada ANTES da validação: quem não é o dono recebe sempre 403.
        return $document !== null && ($this->user()?->can('update', $document) ?? false);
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
