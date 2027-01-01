<?php

namespace App\Http\Requests\Admin;

use App\Rules\Meaningful;
use Illuminate\Foundation\Http\FormRequest;

class RejectDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:5', 'max:500', new Meaningful(3)]];
    }

    public function messages(): array
    {
        return [
            'reason.required' => 'Indique o motivo da rejeição (o dono do registo vai vê-lo).',
            'reason.min' => 'O motivo da rejeição é demasiado curto.',
        ];
    }
}
