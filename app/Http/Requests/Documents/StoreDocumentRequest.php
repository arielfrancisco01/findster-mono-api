<?php

namespace App\Http\Requests\Documents;

use App\Enums\DocumentKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(DocumentKind::class)],
            // Num achado o tipo pode ser desconhecido no início; num perdido é obrigatório.
            'document_type_id' => [
                'nullable', 'integer', 'required_if:kind,lost',
                Rule::exists('document_types', 'id')->where('is_active', true),
            ],
        ];
    }

    public function attributes(): array
    {
        return ['kind' => 'tipo de registo', 'document_type_id' => 'tipo de documento'];
    }

    public function messages(): array
    {
        return ['document_type_id.required_if' => 'Seleccione o tipo de documento.'];
    }
}
