<?php

namespace App\Services\Ocr\Extractors;

use App\Models\DocumentType;
use App\Services\Ocr\OcrResult;

/**
 * 2.º andar do reconhecimento: extrai os dados de UM tipo de documento, com as regras do seu desenho.
 * Só corre depois de o tipo estar confirmado (ver DocumentTypeDetector).
 */
interface DocumentExtractor
{
    /**
     * @return array<string, array{label: string, value: string, confidence: float}> campo => sugestão
     */
    public function extract(OcrResult $ocr, DocumentType $type): array;
}
