<?php

namespace App\Services\Ocr\Extractors;

use App\Models\DocumentType;

/** Escolhe o extractor do tipo de documento (config/ocr_types.php); sem extractor próprio usa o genérico. */
class ExtractorRegistry
{
    public function for(DocumentType $type): DocumentExtractor
    {
        $class = config("ocr_types.types.{$type->slug}.extractor") ?? GenericExtractor::class;

        return app($class);
    }
}
