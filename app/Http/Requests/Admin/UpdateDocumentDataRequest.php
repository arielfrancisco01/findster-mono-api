<?php

namespace App\Http\Requests\Admin;

use Illuminate\Validation\Rule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/** A equipa só corrige os dados comuns a todos os documentos: o nome e o número. */
class UpdateDocumentDataRequest extends FormRequest
{
    private const ALLOWED = ['nome', 'numero'];

    public function authorize(): bool
    {
        return true; // o middleware de permissão já decidiu
    }

    public function rules(): array
    {
        return [
            'document_type_id' => ['sometimes', 'integer', Rule::exists('document_types', 'id')->where('is_active', true)],
            'fields' => ['required_without:document_type_id', 'array', 'min:1'],
            'fields.nome' => ['sometimes', 'string', 'min:3', 'max:255'],
            'fields.numero' => ['sometimes', 'string', 'max:40'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            foreach (array_diff(array_keys((array) $this->input('fields', [])), self::ALLOWED) as $key) {
                $v->errors()->add("fields.{$key}", 'Só é possível corrigir o nome e o número do documento.');
            }
        });
    }

    public function attributes(): array
    {
        return ['fields.nome' => 'nome', 'fields.numero' => 'número do documento'];
    }

    public function messages(): array
    {
        return [
            'fields.required_without' => 'Indique o tipo, o nome ou o número a corrigir.',
            'fields.min' => 'Indique o nome ou o número a corrigir.',
        ];
    }
}
