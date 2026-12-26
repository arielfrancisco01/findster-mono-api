<?php

namespace App\Services\Review;

use App\Enums\DocumentKind;
use App\Enums\DocumentStatus;
use App\Enums\FieldSource;
use App\Events\DocumentReviewed;
use App\Exceptions\ApiException;
use App\Models\Document;
use App\Models\User;
use App\Services\DocumentService;
use App\Services\Matching\MatchingService;
use App\Services\PublicImageService;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Revisão de registos pela equipa (permissão analisar_documentos): corrigir o nome e o número, aprovar e rejeitar
 * achados que ficaram em verificação (a leitura automática não conseguiu proteger a imagem pública).
 */
class DocumentReviewService
{
    /** Estados em que a equipa ainda pode corrigir o nome e o número. */
    private const EDITABLE = [DocumentStatus::EmVerificacao, DocumentStatus::Publicado, DocumentStatus::ComCorrespondencia];

    public function __construct(
        private readonly DocumentService $documents,
        private readonly MatchingService $matching,
        private readonly PublicImageService $publicImages,
    ) {}

    /**
     * Corrige o nome e/ou o número. O número passa pela mesma validação de formato e é guardado na forma
     * canónica; se o registo já estava publicado, as correspondências são recalculadas (as antigas deixam de valer).
     *
     * @param  array<string, string>  $fields  só «nome» e «numero»
     */
    public function updateData(Document $document, User $staff, array $fields): Document
    {
        $this->assertNotOwn($document, $staff);

        if (! in_array($document->status, self::EDITABLE, true)) {
            throw ApiException::conflict('Os dados deste registo já não podem ser editados.');
        }

        $document->loadMissing('type.fields', 'fields');
        $changed = [];

        DB::transaction(function () use ($document, $fields, &$changed) {
            foreach ($fields as $key => $value) {
                $canonical = $this->documents->canonicalFieldValue($document, $key, trim((string) $value));

                if ($document->fields->firstWhere('key', $key)?->value === $canonical) {
                    continue; // não mudou
                }

                $document->fields()->updateOrCreate(['key' => $key], [
                    'value' => $canonical,
                    'source' => FieldSource::Manual,
                    'confidence' => null,
                    'confirmed_at' => now(),
                ]);

                $changed[] = $key;
            }
        });

        if ($changed === []) {
            return $document;
        }

        // Só os nomes dos campos: nunca os valores.
        ActivityLogger::log('document.data_edited_by_staff', $document, ['fields' => $changed], $staff);

        $document->unsetRelation('fields');

        if (in_array($document->status, [DocumentStatus::Publicado, DocumentStatus::ComCorrespondencia], true)) {
            try {
                $this->matching->reset($document);
            } catch (Throwable $e) {
                report($e); // uma falha aqui não desfaz a correcção
            }
        }

        return $document->refresh();
    }

    /**
     * Aprova um achado em verificação e publica-o. Tenta gerar a imagem pública; se não for possível, publica sem
     * imagem (só aparecem o tipo, o local, a data e o nome mascarado), que é o que já se faz com os perdidos.
     */
    public function approve(Document $document, User $staff): Document
    {
        $this->assertReviewable($document, $staff, 'aprovados');
        $document->loadMissing('fields', 'type.fields');

        $present = $document->fields->mapWithKeys(fn ($f) => [$f->key => trim((string) $f->value)]);

        if (($present['nome'] ?? '') === '' || ($present['numero'] ?? '') === '') {
            throw new ApiException('Complete o nome e o número antes de aprovar.', 422, [
                'fields' => ['O nome e o número do documento são obrigatórios.'],
            ]);
        }

        $withImage = $document->images()->where('variant', 'public')->exists() || $this->publicImages->generate($document) !== null;

        DB::transaction(function () use ($document, $staff) {
            $document->transitionTo(DocumentStatus::Publicado);
            $document->forceFill(['review_note' => null, 'reviewed_by_id' => $staff->id, 'reviewed_at' => now()])->save();
        });

        ActivityLogger::log('document.approved', $document, ['public_image' => $withImage], $staff);
        event(new DocumentReviewed($document, true));

        // Procura correspondências (o registo acabou de ficar visível).
        $this->documents->findMatches($document);

        return $document->refresh();
    }

    public function reject(Document $document, User $staff, string $reason): Document
    {
        $this->assertReviewable($document, $staff, 'rejeitados');

        DB::transaction(function () use ($document, $staff, $reason) {
            $document->transitionTo(DocumentStatus::Rejeitado);
            $document->forceFill(['review_note' => $reason, 'reviewed_by_id' => $staff->id, 'reviewed_at' => now()])->save();
        });

        $this->publicImages->discard($document);

        ActivityLogger::log('document.rejected', $document, [], $staff);
        event(new DocumentReviewed($document, false));

        return $document->refresh();
    }

    private function assertReviewable(Document $document, User $staff, string $verb): void
    {
        $this->assertNotOwn($document, $staff);

        if ($document->kind !== DocumentKind::Found || $document->status !== DocumentStatus::EmVerificacao) {
            throw ApiException::conflict("Só os achados em verificação podem ser {$verb}.");
        }
    }

    /** Quem registou o documento não o revê (conflito de interesses). */
    private function assertNotOwn(Document $document, User $staff): void
    {
        if ($document->user_id === $staff->id) {
            throw new ApiException('Não pode rever um registo que submeteu.', 403);
        }
    }
}
