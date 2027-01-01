<?php

namespace App\Http\Requests\Recovery;

use App\Rules\PersonName;
use App\Support\EventDate;
use App\Rules\Meaningful;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** «Avisar-me se aparecer»: registo de perdido com o mínimo necessário (tipo, número e nome). */
class StoreLostAlertRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'document_type_id' => ['required', 'integer', Rule::exists('document_types', 'id')->where('is_active', true)],
            'number' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'min:3', 'max:255', new PersonName],
            // Opcionais: quem perdeu o documento pode não saber quando nem onde.
            'event_date' => EventDate::rules(),
            'municipality_id' => ['nullable', 'integer', 'exists:municipalities,id'],
            'neighbourhood' => ['nullable', 'string', 'max:120', new Meaningful],
            'landmark' => ['nullable', 'string', 'max:160', new Meaningful],
            'description' => ['nullable', 'string', 'max:1000', new Meaningful(3)],
            'truthful' => ['accepted'],
        ];
    }

    public function attributes(): array
    {
        return [
            'document_type_id' => 'tipo de documento', 'number' => 'número do documento', 'name' => 'nome completo',
            'event_date' => 'data', 'municipality_id' => 'município', 'neighbourhood' => 'bairro',
        ];
    }

    public function messages(): array
    {
        return [
            'document_type_id.required' => 'Seleccione o tipo de documento.',
            'document_type_id.exists' => 'O tipo de documento seleccionado não está disponível.',
            'number.required' => 'Indique o número do documento.',
            'name.required' => 'Indique o nome completo que consta no documento.',
            'truthful.accepted' => 'Confirme que os dados fornecidos são verdadeiros.',
        ];
    }
}
