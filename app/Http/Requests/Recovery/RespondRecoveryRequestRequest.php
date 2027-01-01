<?php

namespace App\Http\Requests\Recovery;

use App\Rules\Meaningful;
use Illuminate\Foundation\Http\FormRequest;

class RespondRecoveryRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        // A permissão é verificada ANTES da validação.
        $recovery = $this->route('recoveryRequest');

        return $recovery !== null && ($this->user()?->can('manage', $recovery) ?? false);
    }

    public function rules(): array
    {
        return ['message' => ['required', 'string', 'max:'.config('recovery.max_message_length'), new Meaningful]];
    }

    public function messages(): array
    {
        return ['message.required' => 'Escreva a informação pedida pela equipa.'];
    }
}
