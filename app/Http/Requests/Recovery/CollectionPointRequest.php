<?php

namespace App\Http\Requests\Recovery;

use Illuminate\Foundation\Http\FormRequest;

/** Criar e actualizar pontos de recolha (na actualização todos os campos são opcionais). */
class CollectionPointRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'max:120'],
            'address' => [$required, 'string', 'max:255'],
            'municipality_id' => ['nullable', 'integer', 'exists:municipalities,id'],
            'opening_hours' => ['nullable', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:30'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Indique o nome do ponto de recolha.',
            'address.required' => 'Indique a morada do ponto de recolha.',
            'municipality_id.exists' => 'O município escolhido não existe.',
        ];
    }
}
