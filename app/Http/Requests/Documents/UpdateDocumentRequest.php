<?php

namespace App\Http\Requests\Documents;

use App\Support\EventDate;
use App\Rules\Meaningful;
use App\Models\DocumentTypeField;
use DateTime;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $document = $this->route('document');

        // A permissão é verificada ANTES da validação: quem não é o dono recebe sempre 403.
        return $document !== null && ($this->user()?->can('update', $document) ?? false);
    }

    public function rules(): array
    {
        return [
            'document_type_id' => ['nullable', 'integer', Rule::exists('document_types', 'id')->where('is_active', true)],
            'event_date' => EventDate::rules(),
            'municipality_id' => ['nullable', 'integer', Rule::exists('municipalities', 'id')->where('is_active', true)],
            'neighbourhood' => ['nullable', 'string', 'max:120', new Meaningful],
            'landmark' => ['nullable', 'string', 'max:160', new Meaningful],
            'description' => ['nullable', 'string', 'max:1000', new Meaningful(3)],
            'fields' => ['sometimes', 'array'],
            'fields.*' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** Valida que os campos enviados existem no tipo de documento e que as datas são válidas. */
    public function after(): array
    {
        return [function (Validator $validator) {
            $fields = $this->input('fields');

            if (! is_array($fields) || $fields === []) {
                return;
            }

            $document = $this->route('document');
            $typeId = $this->has('document_type_id') ? $this->input('document_type_id') : $document->document_type_id;

            if (! $typeId) {
                $validator->errors()->add('fields', 'Seleccione o tipo de documento antes de preencher os campos.');

                return;
            }

            $kinds = DocumentTypeField::where('document_type_id', $typeId)->pluck('kind', 'key');

            foreach ($fields as $key => $value) {
                if (! $kinds->has($key)) {
                    $validator->errors()->add("fields.{$key}", 'Este campo não existe para o tipo de documento seleccionado.');

                    continue;
                }

                if ($kinds[$key] === 'date' && filled($value)) {
                    $parsed = DateTime::createFromFormat('!Y-m-d', (string) $value);

                    if (! $parsed || $parsed->format('Y-m-d') !== $value) {
                        $validator->errors()->add("fields.{$key}", 'Indique uma data válida (AAAA-MM-DD).');
                    }
                }
            }
        }];
    }

    public function attributes(): array
    {
        return [
            'document_type_id' => 'tipo de documento',
            'event_date' => 'data',
            'municipality_id' => 'município',
            'neighbourhood' => 'bairro',
            'landmark' => 'ponto de referência',
            'description' => 'descrição',
        ];
    }

    public function messages(): array
    {
        return [
            'event_date.before_or_equal' => 'A data não pode estar no futuro.',
            'event_date.date_format' => 'Indique uma data válida (AAAA-MM-DD).',
        ];
    }
}
