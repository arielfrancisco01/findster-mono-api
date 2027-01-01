<?php

namespace App\Http\Requests\Recovery;

use App\Rules\Meaningful;
use Illuminate\Foundation\Http\FormRequest;

class CompleteDeliveryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // A equipa confirma que verificou a identidade de quem levantou; o número do documento do
            // requerente nunca é guardado.
            'identity_verified' => ['accepted'],
            'note' => ['nullable', 'string', 'max:500', new Meaningful],
        ];
    }

    public function messages(): array
    {
        return ['identity_verified.accepted' => 'Confirme que verificou a identidade de quem levanta o documento.'];
    }
}
