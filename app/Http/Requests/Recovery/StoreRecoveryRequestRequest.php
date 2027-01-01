<?php

namespace App\Http\Requests\Recovery;

use App\Rules\Meaningful;
use Illuminate\Foundation\Http\FormRequest;

class StoreRecoveryRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $answerMax = (int) config('recovery.max_answer_length');

        return [
            'found_code' => ['required', 'string', 'max:20'],
            'lost_code' => ['nullable', 'string', 'max:20'],
            'message' => ['nullable', 'string', 'max:'.config('recovery.max_message_length'), new Meaningful],
            'answers' => ['present', 'array', 'max:20'],
            'answers.*.question_id' => ['required', 'integer'],
            'answers.*.answer' => ['required', 'string', "max:{$answerMax}", new Meaningful(1)],
        ];
    }

    public function messages(): array
    {
        return [
            'found_code.required' => 'Indique o código do documento achado.',
            'answers.present' => 'Responda às perguntas de verificação.',
            'answers.*.answer.required' => 'Responda a todas as perguntas de verificação.',
            'answers.*.answer.max' => 'Uma das respostas é demasiado longa.',
            'message.max' => 'A mensagem é demasiado longa.',
        ];
    }
}
