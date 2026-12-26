<?php

namespace App\Http\Requests\Recovery;

use Illuminate\Foundation\Http\FormRequest;

class RejectRecoveryRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:5', 'max:500']];
    }

    public function messages(): array
    {
        return [
            'reason.required' => 'Indique o motivo da rejeição.',
            'reason.min' => 'O motivo da rejeição é demasiado curto.',
        ];
    }
}
