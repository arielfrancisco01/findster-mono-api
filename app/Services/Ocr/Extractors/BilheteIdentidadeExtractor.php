<?php

namespace App\Services\Ocr\Extractors;

use App\Models\DocumentType;
use App\Services\Ocr\OcrResult;

/**
 * Bilhete de Identidade: extrai o nome e o número (os dados comuns à frente de todos os documentos suportados).
 * Usa os rótulos configurados e, se o número não vier junto ao rótulo, procura-o em qualquer ponto pelo
 * formato exacto (9 algarismos + 2 letras + 3 algarismos).
 *
 * A filiação e a data de nascimento NÃO se extraem, mas os seus rótulos continuam a marcar onde o nome
 * termina (senão o nome engolia a filiação, que vem logo a seguir).
 */
class BilheteIdentidadeExtractor extends GenericExtractor
{
    protected function stopLabels(): array
    {
        return ['filiacao', 'filiação', 'assinatura do titular', 'data de nascimento', 'nascimento'];
    }

    public function extract(OcrResult $ocr, DocumentType $type): array
    {
        $out = parent::extract($ocr, $type);

        // Pontuação perdida pelo OCR («Da, Silva») não faz parte de um nome.
        if (isset($out['nome'])) {
            $out['nome']['value'] = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/[^\p{L}\s\'’-]+/u', ' ', $out['nome']['value'])));
        }

        if (! isset($out['numero'])) {
            $pattern = $this->identifierPattern($type, '^\d{9}[A-Z]{2}\d{3}$');
            $found = $this->findByPattern($this->candidates($ocr), $pattern, ['bilhete', 'identidade']);

            if ($found !== null) {
                $out += $this->suggest($type, 'numero', $found['value'], $found['confidence']);
            }
        }

        return $out;
    }
}
