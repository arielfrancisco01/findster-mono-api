<?php

namespace App\Http\Requests\Recovery;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SearchByNumberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'document_type_id' => ['required', 'integer', Rule::exists('document_types', 'id')->where('is_active', true)],
            // O formato é validado pelo tipo de documento (config/document_numbers.php).
            'number' => ['required', 'string', 'max:40'],
        ];
    }

    public function attributes(): array
    {
        return ['document_type_id' => 'tipo de documento', 'number' => 'número do documento'];
    }

    public function messages(): array
    {
        return [
            'document_type_id.required' => 'Seleccione o tipo de documento.',
            'document_type_id.exists' => 'O tipo de documento seleccionado não está disponível.',
            'number.required' => 'Indique o número do documento.',
        ];
    }
}
