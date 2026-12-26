<?php

namespace App\Services\Ocr\Extractors;

use App\Models\DocumentType;
use App\Services\Ocr\FieldExtractor;
use App\Services\Ocr\OcrResult;

/** Extractor por rótulos impressos e padrões (configurados em cada campo). Para tipos sem extractor próprio. */
class GenericExtractor extends BaseExtractor
{
    public function __construct(protected readonly FieldExtractor $fields) {}

    /** Rótulos que marcam o fim de um valor mesmo sem se extrair o dado a que pertencem. @return list<string> */
    protected function stopLabels(): array
    {
        return [];
    }

    public function extract(OcrResult $ocr, DocumentType $type): array
    {
        return $this->fields->extract($ocr, $type->fields, $this->stopLabels());
    }
}
