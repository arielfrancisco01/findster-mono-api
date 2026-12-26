<?php

namespace App\Services\Recovery;

use App\Enums\DocumentKind;
use App\Enums\DocumentStatus;
use App\Enums\RecoveryEventType;
use App\Enums\RecoveryStatus;
use App\Events\RecoveryStatusChanged;
use App\Exceptions\ApiException;
use App\Models\CollectionPoint;
use App\Models\Document;
use App\Models\DocumentTypeQuestion;
use App\Models\RecoveryRequest;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Regras do pedido de recuperação: o requerente responde às perguntas de verificação do tipo de documento,
 * a equipa analisa (aprova, rejeita ou pede informação) e a entrega fecha o ciclo.
 *
 * Um pedido NÃO muda o estado do documento (para ninguém poder bloquear um achado só com pedidos);
 * só a aprovação o passa a «em_recuperacao».
 */
class RecoveryService
{
    /** Perguntas de verificação activas do tipo de documento do achado. @return Collection<int, DocumentTypeQuestion> */
    public function questionsFor(Document $found): Collection
    {
        return DocumentTypeQuestion::query()
            ->where('document_type_id', $found->document_type_id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();
    }

    /**
     * @param  list<array{question_id?: int|string, answer?: string}>  $answers
     */
    public function create(User $claimant, Document $found, array $answers, ?Document $lost = null, ?string $message = null): RecoveryRequest
    {
        if ($found->kind !== DocumentKind::Found || ! $this->isAvailable($found)) {
            throw ApiException::conflict('Este documento não está disponível para pedidos de recuperação.');
        }

        if ($found->user_id === $claimant->id) {
            throw ApiException::conflict('Não pode pedir a recuperação de um documento que registou como achado.');
        }

        $open = RecoveryRequest::query()
            ->where('claimant_id', $claimant->id)
            ->whereIn('status', $this->openValues());

        if ((clone $open)->where('found_document_id', $found->id)->exists()) {
            throw ApiException::conflict('Já tem um pedido em curso para este documento.');
        }

        if ($open->count() >= (int) config('recovery.max_open_per_user')) {
            throw ApiException::conflict('Atingiu o limite de pedidos em curso. Aguarde a resposta ou cancele algum pedido.');
        }

        if ($lost !== null) {
            $valid = $lost->kind === DocumentKind::Lost
                && $lost->user_id === $claimant->id
                && $lost->document_type_id === $found->document_type_id;

            if (! $valid) {
                throw new ApiException('O registo de perda indicado não é seu ou não é do mesmo tipo de documento.', 422, [
                    'lost_code' => ['Indique um registo de perda seu e do mesmo tipo de documento.'],
                ]);
            }
        }

        $questions = $this->questionsFor($found);
        $byQuestion = collect($answers)->mapWithKeys(
            fn ($a) => [(int) ($a['question_id'] ?? 0) => trim((string) ($a['answer'] ?? ''))]
        );

        if ($questions->contains(fn ($q) => ($byQuestion[$q->id] ?? '') === '')) {
            throw ValidationException::withMessages(['answers' => ['Responda a todas as perguntas de verificação.']]);
        }

        return DB::transaction(function () use ($claimant, $found, $lost, $message, $questions, $byQuestion) {
            $request = RecoveryRequest::create([
                'found_document_id' => $found->id,
                'claimant_id' => $claimant->id,
                'lost_document_id' => $lost?->id,
                'status' => RecoveryStatus::Pendente,
                'claimant_message' => $message !== null && trim($message) !== '' ? trim($message) : null,
            ]);

            $request->update(['public_code' => 'R-'.(1000 + $request->id)]);

            foreach ($questions as $index => $question) {
                $request->answers()->create([
                    'question_id' => $question->id,
                    'question' => $question->question,
                    'answer' => $byQuestion[$question->id],
                    'sort_order' => $index,
                ]);
            }

            $this->record($request, RecoveryEventType::Criado, $claimant, null, RecoveryStatus::Pendente);

            return $request;
        });
    }

    /** A equipa assume a análise. */
    public function start(RecoveryRequest $request, User $staff): RecoveryRequest
    {
        $this->assertNotOwn($request, $staff);

        return $this->move($request, RecoveryStatus::EmAnalise, RecoveryEventType::AnaliseIniciada, $staff, null, [
            'reviewer_id' => $staff->id,
            'reviewed_at' => now(),
        ]);
    }

    public function requestInfo(RecoveryRequest $request, User $staff, string $message): RecoveryRequest
    {
        $this->assertNotOwn($request, $staff);

        return $this->move($request, RecoveryStatus::AguardaInformacao, RecoveryEventType::InformacaoPedida, $staff, $message, [
            'decision_note' => $message,
        ]);
    }

    /** O requerente responde ao pedido de informação e o pedido volta à análise. */
    public function provideInfo(RecoveryRequest $request, User $claimant, string $message): RecoveryRequest
    {
        return $this->move($request, RecoveryStatus::EmAnalise, RecoveryEventType::InformacaoEnviada, $claimant, $message);
    }

    public function approve(RecoveryRequest $request, User $staff, CollectionPoint $point, ?string $note = null): RecoveryRequest
    {
        $this->assertNotOwn($request, $staff);

        if (! $point->is_active) {
            throw new ApiException('O ponto de recolha escolhido não está activo.', 422, [
                'collection_point_id' => ['Escolha um ponto de recolha activo.'],
            ]);
        }

        return DB::transaction(function () use ($request, $staff, $point, $note) {
            // Bloqueia o achado para que dois pedidos não sejam aprovados ao mesmo tempo.
            $found = Document::query()->whereKey($request->found_document_id)->lockForUpdate()->firstOrFail();

            if (! $this->isAvailable($found)) {
                throw ApiException::conflict('Este documento já tem um pedido aprovado ou deixou de estar disponível.');
            }

            $approved = $this->move($request, RecoveryStatus::Aprovado, RecoveryEventType::Aprovado, $staff, $note, [
                'collection_point_id' => $point->id,
                'approved_at' => now(),
                'collect_until' => now()->addDays((int) config('recovery.collect_days'))->toDateString(),
                'decision_note' => $note,
            ]);

            $found->transitionTo(DocumentStatus::EmRecuperacao);

            return $approved;
        });
    }

    public function reject(RecoveryRequest $request, User $staff, string $reason): RecoveryRequest
    {
        $this->assertNotOwn($request, $staff);

        $wasApproved = $request->status === RecoveryStatus::Aprovado;

        $rejected = $this->move($request, RecoveryStatus::Rejeitado, RecoveryEventType::Rejeitado, $staff, $reason, [
            'decision_note' => $reason,
        ]);

        if ($wasApproved) {
            $this->release($request->foundDocument);
        }

        return $rejected;
    }

    public function cancel(RecoveryRequest $request, User $claimant): RecoveryRequest
    {
        $wasApproved = $request->status === RecoveryStatus::Aprovado;

        $cancelled = $this->move($request, RecoveryStatus::Cancelado, RecoveryEventType::Cancelado, $claimant, null, [
            'cancelled_at' => now(),
        ]);

        if ($wasApproved) {
            $this->release($request->foundDocument);
        }

        return $cancelled;
    }

    /** Entrega: o achado passa a «devolvido» e os outros pedidos desse documento são encerrados. */
    public function complete(RecoveryRequest $request, User $staff, ?string $note = null): RecoveryRequest
    {
        $this->assertNotOwn($request, $staff);

        return DB::transaction(function () use ($request, $staff, $note) {
            $completed = $this->move($request, RecoveryStatus::Concluido, RecoveryEventType::Concluido, $staff, $note, [
                'delivered_by_id' => $staff->id,
                'completed_at' => now(),
            ]);

            $found = $request->foundDocument;
            $found->transitionTo(DocumentStatus::Devolvido);

            // O requerente já tem o documento: o registo de perda dele deixa de estar activo.
            $lost = $request->lostDocument;
            if ($lost !== null && $lost->status->canTransitionTo(DocumentStatus::Encerrado)) {
                $lost->transitionTo(DocumentStatus::Encerrado);
            }

            RecoveryRequest::query()
                ->where('found_document_id', $found->id)
                ->whereKeyNot($request->id)
                ->whereIn('status', $this->openValues())
                ->get()
                ->each(fn (RecoveryRequest $other) => $this->move(
                    $other, RecoveryStatus::Rejeitado, RecoveryEventType::Rejeitado, null,
                    'Este documento já foi entregue ao seu titular.',
                    ['decision_note' => 'Este documento já foi entregue ao seu titular.'],
                ));

            return $completed;
        });
    }

    /** Pedidos aprovados cujo prazo de levantamento terminou: expiram e o documento volta a ficar disponível. */
    public function expireOverdue(): int
    {
        $count = 0;

        RecoveryRequest::query()
            ->where('status', RecoveryStatus::Aprovado)
            ->whereDate('collect_until', '<', now()->toDateString())
            ->with('foundDocument')
            ->get()
            ->each(function (RecoveryRequest $request) use (&$count) {
                $this->move($request, RecoveryStatus::Cancelado, RecoveryEventType::Expirado, null,
                    'O prazo para levantar o documento terminou.', ['cancelled_at' => now()]);

                $this->release($request->foundDocument);
                $count++;
            });

        return $count;
    }

    /** O achado só pode ser reclamado (e aprovado) enquanto está publicado. */
    private function isAvailable(Document $found): bool
    {
        return in_array($found->status, [DocumentStatus::Publicado, DocumentStatus::ComCorrespondencia], true);
    }

    /** Volta a «publicado» se já não há nenhum pedido aprovado para o documento. */
    private function release(Document $found): void
    {
        $found->refresh();

        if ($found->status !== DocumentStatus::EmRecuperacao) {
            return;
        }

        $stillApproved = RecoveryRequest::query()
            ->where('found_document_id', $found->id)
            ->where('status', RecoveryStatus::Aprovado)
            ->exists();

        if (! $stillApproved) {
            $found->transitionTo(DocumentStatus::Publicado);
        }
    }

    /** Quem submeteu o pedido não o pode analisar (conflito de interesses). */
    private function assertNotOwn(RecoveryRequest $request, User $staff): void
    {
        if ($request->claimant_id === $staff->id) {
            throw new ApiException('Não pode analisar um pedido que submeteu.', 403);
        }
    }

    /** @return list<string> */
    private function openValues(): array
    {
        return array_map(fn (RecoveryStatus $s) => $s->value, RecoveryStatus::open());
    }

    private function move(
        RecoveryRequest $request,
        RecoveryStatus $to,
        RecoveryEventType $type,
        ?User $actor,
        ?string $note = null,
        array $attributes = [],
    ): RecoveryRequest {
        $from = $request->status;

        if (! $from->canTransitionTo($to)) {
            throw ApiException::conflict('Esta operação não é possível no estado actual do pedido.');
        }

        $request->fill($attributes + ['status' => $to])->save();

        $this->record($request, $type, $actor, $from, $to, $note);

        return $request;
    }

    private function record(RecoveryRequest $request, RecoveryEventType $type, ?User $actor, ?RecoveryStatus $from, RecoveryStatus $to, ?string $note = null): void
    {
        $request->events()->create([
            'user_id' => $actor?->id,
            'type' => $type,
            'from_status' => $from,
            'to_status' => $to,
            'note' => $note,
        ]);

        // Só identificadores e estados: nunca respostas, notas nem dados pessoais.
        ActivityLogger::log('recovery.'.$type->value, $request, ['from' => $from?->value, 'to' => $to->value], $actor);

        event(new RecoveryStatusChanged($request, $from, $to));
    }
}
