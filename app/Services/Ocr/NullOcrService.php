<?php

namespace App\Services\Ocr;

use App\Exceptions\OcrException;

/** Usado quando OCR_DRIVER=none. O registo manual continua disponível. */
class NullOcrService implements OcrServiceInterface
{
    public function name(): string
    {
        return 'none';
    }

    public function recognize(string $absolutePath): OcrResult
    {
        throw new OcrException('O reconhecimento automático não está disponível neste momento.');
    }
}
