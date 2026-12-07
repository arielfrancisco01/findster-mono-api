<?php

namespace App\Http\Requests\Documents;

use Illuminate\Foundation\Http\FormRequest;

class UploadImageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.config('findster.uploads.max_kb')],
        ];
    }

    public function attributes(): array
    {
        return ['image' => 'fotografia'];
    }

    public function messages(): array
    {
        $mb = round(config('findster.uploads.max_kb') / 1024);

        return [
            'image.required' => 'Carregue a fotografia do documento.',
            'image.mimes' => 'Formato inválido. Envie uma imagem JPG, PNG ou WebP.',
            'image.max' => "Ficheiro demasiado grande. O limite é {$mb} MB.",
            'image.uploaded' => 'Não foi possível carregar o ficheiro. Tente novamente.',
        ];
    }
}
