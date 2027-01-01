<?php

namespace App\Http\Requests\Recovery;

use App\Rules\Meaningful;
use Illuminate\Foundation\Http\FormRequest;

class RequestInfoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // o middleware de permissão já decidiu
    }

    public function rules(): array
    {
        return ['message' => ['required', 'string', 'max:'.config('recovery.max_message_length'), new Meaningful(3)]];
    }

    public function messages(): array
    {
        return ['message.required' => 'Indique a informação que pretende pedir ao requerente.'];
    }
}
