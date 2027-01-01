<?php

namespace App\Http\Requests\Recovery;

use App\Rules\Meaningful;
use Illuminate\Foundation\Http\FormRequest;

class ApproveRecoveryRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'collection_point_id' => ['required', 'integer', 'exists:collection_points,id'],
            'note' => ['nullable', 'string', 'max:500', new Meaningful],
        ];
    }

    public function messages(): array
    {
        return [
            'collection_point_id.required' => 'Escolha o ponto de recolha.',
            'collection_point_id.exists' => 'O ponto de recolha escolhido não existe.',
        ];
    }
}
