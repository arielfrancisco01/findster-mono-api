<?php

namespace App\Http\Requests\Documents;

use Illuminate\Validation\Rule;

/**
 * Confirmação dos campos revistos pelo utilizador. Reutiliza a verificação de campos
 * e datas do UpdateDocumentRequest (o método after()).
 */
class AcceptOcrRequest extends UpdateDocumentRequest
{
    public function rules(): array
    {
        return [
            'document_type_id' => ['nullable', 'integer', Rule::exists('document_types', 'id')->where('is_active', true)],
            'fields' => ['required', 'array'],
            'fields.*' => ['nullable', 'string', 'max:255'],
        ];
    }
}
