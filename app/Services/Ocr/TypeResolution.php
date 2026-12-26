<?php

namespace App\Services\Ocr;

use App\Models\DocumentType;

/**
 * Decisão do 1.º andar: com que tipo se pode extrair (ou porque não se pode).
 * Só se extrai quando {@see $type} não é nulo.
 */
final class TypeResolution
{
    public const OK = 'confirmado';

    public const SUGGESTED = 'sugerido';       // o utilizador ainda não escolhera o tipo; a leitura sugere um

    public const DIFFERENT = 'tipo_diferente'; // a fotografia mostra outro tipo que não o escolhido

    public const UNCONFIRMED = 'tipo_nao_confirmado'; // o tipo escolhido não aparece na fotografia

    public const SEVERAL = 'varios_documentos';  // vários tipos e nenhum escolhido

    public const UNRECOGNISED = 'tipo_nao_reconhecido';

    /** @param  list<DocumentType>  $candidates */
    public function __construct(
        public readonly string $status,
        public readonly ?DocumentType $type,
        public readonly ?DocumentType $suggested = null,
        public readonly array $candidates = [],
    ) {}

    public function canExtract(): bool
    {
        return $this->type !== null;
    }
}
