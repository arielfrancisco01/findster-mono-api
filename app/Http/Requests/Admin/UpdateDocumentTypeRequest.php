<?php

namespace App\Http\Requests\Admin;

use App\Rules\Meaningful;
use App\Models\DocumentType;
use App\Support\DocumentNumber;
use App\Support\Normalizer;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class UpdateDocumentTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'min:3', 'max:120', new Meaningful(3)],
            'is_active' => ['sometimes', 'boolean'],
            'number_format' => ['sometimes', 'array'],
            'number_format.pattern' => ['sometimes', 'string', 'max:160'],
            'number_format.example' => ['sometimes', 'nullable', 'string', 'max:60', new Meaningful],
            'number_format.hint' => ['sometimes', 'nullable', 'string', 'max:200', new Meaningful(3)],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if ($v->errors()->isNotEmpty() || ! $this->has('number_format')) {
                return;
            }

            /** @var DocumentType $type */
            $type = $this->route('documentType')->loadMissing('fields');
            $current = DocumentNumber::format($type);
            $format = $this->input('number_format');
            $pattern = $format['pattern'] ?? $current['pattern'];
            $example = array_key_exists('example', $format) ? $format['example'] : $current['example'];

            if (! $type->fields->contains('is_identifier', true)) {
                $v->errors()->add('number_format', 'Este tipo de documento não tem campo de número.');

                return;
            }

            if ($message = self::patternProblem($pattern)) {
                $v->errors()->add('number_format.pattern', $message);

                return;
            }

            if ($example !== null && $example !== '' && ! preg_match('~'.$pattern.'~', Normalizer::identifier($example))) {
                $v->errors()->add('number_format.example', 'O exemplo não respeita o formato indicado.');
            }
        });
    }

    /**
     * O padrão aplica-se ao número em maiúsculas e sem espaços nem hífenes. Só se aceitam classes de caracteres e
     * quantificadores (sem grupos nem alternativas): assim o padrão não pode ser escrito de forma a bloquear o servidor.
     */
    public static function patternProblem(string $pattern): ?string
    {
        if (! str_starts_with($pattern, '^') || ! str_ends_with($pattern, '$')) {
            return 'O padrão tem de começar em «^» e acabar em «$».';
        }

        // Retira as classes de caracteres [...] para procurar grupos fora delas.
        $outside = preg_replace('/\[(?:\\\\.|[^\]\\\\])*\]/', '', $pattern);

        if ($outside === null || preg_match('/(?<!\\\\)[()|]/', $outside)) {
            return 'Use apenas classes de caracteres e quantificadores (sem grupos nem alternativas).';
        }

        if (@preg_match('~'.$pattern.'~', '') === false) {
            return 'O padrão não é uma expressão válida.';
        }

        return null;
    }

    public function attributes(): array
    {
        return ['number_format.pattern' => 'padrão', 'number_format.example' => 'exemplo', 'number_format.hint' => 'dica'];
    }
}
