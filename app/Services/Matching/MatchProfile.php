<?php

namespace App\Services\Matching;

use App\Models\Document;
use App\Models\DocumentField;
use App\Support\Normalizer;

/**
 * Dados de um registo já preparados para comparação (valores decifrados e normalizados, só em memória).
 */
final class MatchProfile
{
    /**
     * @param  array<string, string>  $secondary  chave do campo => valor normalizado (exclui nome e número)
     */
    public function __construct(
        public readonly ?int $typeId,
        public readonly ?int $municipalityId,
        public readonly ?string $eventDate, // Y-m-d
        public readonly ?string $name,
        public readonly ?string $identifier, // normalizado
        public readonly array $secondary = [],
    ) {}

    /** Requer as relações "type.fields" e "fields" carregadas. */
    public static function fromDocument(Document $document): self
    {
        $identifierKeys = $document->type?->fields->where('is_identifier', true)->pluck('key')->all() ?? [];
        $values = $document->fields->mapWithKeys(fn (DocumentField $f) => [$f->key => (string) $f->value]);

        $name = trim((string) ($values[DocumentField::NAME_KEY] ?? ''));

        $identifier = null;
        foreach ($identifierKeys as $key) {
            $normalized = Normalizer::identifier($values[$key] ?? null);

            if (strlen($normalized) >= Normalizer::MIN_IDENTIFIER_LENGTH) {
                $identifier = $normalized;
                break;
            }
        }

        $secondary = [];
        foreach ($values as $key => $value) {
            if ($key === DocumentField::NAME_KEY || in_array($key, $identifierKeys, true)) {
                continue;
            }

            $normalized = Normalizer::text($value);

            if ($normalized !== '') {
                $secondary[$key] = $normalized;
            }
        }

        return new self(
            $document->document_type_id,
            $document->municipality_id,
            $document->event_date?->toDateString(),
            $name !== '' ? $name : null,
            $identifier,
            $secondary,
        );
    }

    /** O número do documento é a chave da correspondência: sem ele não há nada a comparar. */
    public function hasIdentifier(): bool
    {
        return $this->identifier !== null;
    }
}
