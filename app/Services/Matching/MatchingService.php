<?php

namespace App\Services\Matching;

use App\Enums\DocumentKind;
use App\Enums\DocumentStatus;
use App\Enums\MatchClassification;
use App\Enums\MatchStatus;
use App\Events\DocumentMatched;
use App\Exceptions\ApiException;
use App\Models\Document;
use App\Models\DocumentMatch;
use App\Support\ActivityLogger;
use App\Support\BlindIndex;
use Illuminate\Support\Collection;

/**
 * Procura correspondências para um registo publicado. O número do documento é a chave:
 *  1. candidatos pelo índice cego (mesmo tipo e EXACTAMENTE o mesmo número, sem decifrar nada);
 *  2. o nome, os restantes campos e o contexto (município, data) só reforçam ou enfraquecem a correspondência.
 */
class MatchingService
{
    public function __construct(private readonly MatchScorer $scorer) {}

    /** @return Collection<int, DocumentMatch> correspondências criadas ou actualizadas */
    public function run(Document $document): Collection
    {
        if (! in_array($document->status, DocumentStatus::publiclyVisible(), true)) {
            return collect();
        }

        $document->load(['type.fields', 'fields']);
        $profile = MatchProfile::fromDocument($document);

        if (! $profile->hasIdentifier()) {
            return collect();
        }

        $isLost = $document->kind === DocumentKind::Lost;
        $results = collect();

        foreach ($this->candidates($document, $profile, $isLost) as $candidate) {
            $other = MatchProfile::fromDocument($candidate);
            $scored = $isLost ? $this->scorer->score($profile, $other) : $this->scorer->score($other, $profile);

            if ($scored === null || ($class = MatchClassification::fromScore($scored['score'])) === null) {
                continue;
            }

            $results->push($this->store(
                $isLost ? $document : $candidate,
                $isLost ? $candidate : $document,
                $scored,
                $class,
            ));
        }

        foreach ($results as $match) {
            $this->syncStatuses($match);
        }

        return $results;
    }

    /**
     * Os dados de um registo mudaram (ex.: a equipa corrigiu o número): as correspondências antigas deixam de valer.
     * Apagam-se, libertam-se os estados «com correspondência» que dependiam delas e procura-se de novo.
     *
     * @return Collection<int, DocumentMatch>
     */
    public function reset(Document $document): Collection
    {
        $matches = DocumentMatch::query()
            ->where('lost_document_id', $document->id)
            ->orWhere('found_document_id', $document->id)
            ->get();

        $otherIds = $matches
            ->flatMap(fn (DocumentMatch $m) => [$m->lost_document_id, $m->found_document_id])
            ->unique()
            ->reject(fn ($id) => $id === $document->id);

        DocumentMatch::query()->whereIn('id', $matches->pluck('id'))->delete();

        foreach (Document::query()->whereIn('id', $otherIds)->get() as $other) {
            $this->releaseStatus($other);
        }

        $this->releaseStatus($document->refresh());

        return $this->run($document->refresh());
    }

    /** O dono do perdido indica que não é o seu documento. */
    public function dismiss(DocumentMatch $match): DocumentMatch
    {
        if ($match->status === MatchStatus::Descartada) {
            throw ApiException::conflict('Esta correspondência já foi descartada.');
        }

        $match->update(['status' => MatchStatus::Descartada, 'dismissed_at' => now()]);

        ActivityLogger::log('match.dismissed', $match, ['classification' => $match->classification->value]);

        $this->releaseStatus($match->lostDocument);
        $this->releaseStatus($match->foundDocument);

        return $match;
    }

    /**
     * Achados (ou perdidos) do mesmo tipo com EXACTAMENTE o mesmo número, procurados pelo índice cego:
     * nada é decifrado para os encontrar.
     *
     * @return Collection<int, Document>
     */
    private function candidates(Document $document, MatchProfile $profile, bool $isLost): Collection
    {
        $hash = BlindIndex::hash($profile->identifier);

        return Document::query()
            ->where('kind', $isLost ? DocumentKind::Found : DocumentKind::Lost)
            ->publiclyVisible()
            ->where('user_id', '!=', $document->user_id)
            ->where('document_type_id', $document->document_type_id)
            ->whereHas('fields', fn ($q) => $q->where('value_blind_index', $hash))
            ->with(['type.fields', 'fields'])
            ->limit((int) config('matching.max_candidates'))
            ->get();
    }

    private function store(Document $lost, Document $found, array $scored, MatchClassification $class): DocumentMatch
    {
        $match = DocumentMatch::firstOrNew(['lost_document_id' => $lost->id, 'found_document_id' => $found->id]);
        $previous = $match->exists ? $match->classification : null;

        $match->fill(['score' => $scored['score'], 'classification' => $class, 'breakdown' => $scored['breakdown']]);

        if (! $match->exists) {
            $match->status = MatchStatus::Ativa;
        }

        $match->save();

        // Só notifica quando a correspondência passa a ser provável ou forte (as fracas ficam apenas na lista,
        // sem aviso) e nunca se estiver descartada. Não volta a notificar se a classe se mantiver.
        $isNew = $previous === null;
        $upgraded = $previous !== null && $class->rank() > $previous->rank();

        if ($match->status === MatchStatus::Ativa && ($isNew || $upgraded)) {
            // Só classes e pontuação; nunca nomes nem números.
            ActivityLogger::log('match.created', $match, ['classification' => $class->value, 'score' => $match->score]);

            if ($class !== MatchClassification::Fraca) {
                $match->update(['notified_at' => now()]);

                event(new DocumentMatched($match));
            }
        }

        return $match->setRelation('lostDocument', $lost)->setRelation('foundDocument', $found);
    }

    /**
     * Uma correspondência forte e activa põe os dois registos em «com correspondência».
     * As fracas e prováveis só notificam o dono (evita que alguém sonde números e veja o estado público mudar).
     */
    private function syncStatuses(DocumentMatch $match): void
    {
        if ($match->status !== MatchStatus::Ativa || $match->classification !== MatchClassification::Forte) {
            return;
        }

        foreach ([$match->lostDocument, $match->foundDocument] as $document) {
            if ($document->status === DocumentStatus::Publicado) {
                $document->transitionTo(DocumentStatus::ComCorrespondencia);
            }
        }
    }

    /** Volta a «publicado» se o registo já não tem nenhuma correspondência forte activa. */
    private function releaseStatus(Document $document): void
    {
        if ($document->status !== DocumentStatus::ComCorrespondencia) {
            return;
        }

        $stillStrong = DocumentMatch::query()
            ->where('status', MatchStatus::Ativa)
            ->where('classification', MatchClassification::Forte)
            ->where(fn ($q) => $q->where('lost_document_id', $document->id)->orWhere('found_document_id', $document->id))
            ->exists();

        if (! $stillStrong) {
            $document->transitionTo(DocumentStatus::Publicado);
        }
    }
}
