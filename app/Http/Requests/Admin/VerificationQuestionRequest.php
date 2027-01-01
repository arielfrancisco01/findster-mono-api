<?php

namespace App\Http\Requests\Admin;

use App\Rules\Meaningful;
use Illuminate\Foundation\Http\FormRequest;

class VerificationQuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'question' => [$required, 'string', 'min:5', 'max:255', new Meaningful(5)],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'question.required' => 'Escreva a pergunta de verificação.',
            'question.min' => 'A pergunta é demasiado curta.',
        ];
    }
}
