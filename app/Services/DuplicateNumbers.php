<?php

namespace App\Services;

use App\Enums\DocumentKind;
use App\Enums\DocumentStatus;
use App\Models\Document;
use App\Support\BlindIndex;
use Illuminate\Validation\ValidationException;

/**
 * Um número não pode estar em dois registos activos do mesmo lado (dois perdidos ou dois achados),
 * nem a mesma pessoa registar o mesmo documento como perdido e achado.
 * Um perdido e um achado de pessoas diferentes são, pelo contrário, a correspondência que se procura.
 */
class DuplicateNumbers
{
    /** Rascunhos e registos terminados não ocupam o número. */
    private const INACTIVE = [
        DocumentStatus::Pendente, DocumentStatus::Rejeitado, DocumentStatus::Encerrado, DocumentStatus::Devolvido,
    ];

    public function assertAvailable(Document $document, int $typeId, string $number, string $errorKey): void
    {
        $hash = BlindIndex::forIdentifier($number);

        if ($hash === null) {
            return;
        }

        $others = Document::query()
            ->whereKeyNot($document->id)
            ->where('document_type_id', $typeId)
            ->whereNotIn('status', array_map(fn (DocumentStatus $s) => $s->value, self::INACTIVE))
            ->whereHas('fields', fn ($q) => $q->where('value_blind_index', $hash));

        if ((clone $others)->where('kind', $document->kind)->exists()) {
            $side = $document->kind === DocumentKind::Lost ? 'como perdido' : 'como achado';

            // Sem código nem dono: não se revela o registo de outra pessoa.
            throw ValidationException::withMessages([
                $errorKey => ["Já existe um registo activo {$side} com este número. Se o documento é seu, contacte a equipa."],
            ]);
        }

        $own = (clone $others)->where('user_id', $document->user_id)->first();

        if ($own !== null) {
            throw ValidationException::withMessages([
                $errorKey => ["Já tem este documento registado ({$own->public_code})."],
            ]);
        }
    }
}
