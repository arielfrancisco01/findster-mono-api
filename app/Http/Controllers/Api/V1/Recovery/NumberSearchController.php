<?php

namespace App\Http\Controllers\Api\V1\Recovery;

use App\Enums\DocumentKind;
use App\Enums\DocumentStatus;
use App\Enums\RecoveryStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Recovery\SearchByNumberRequest;
use App\Http\Resources\PublicDocumentResource;
use App\Models\Document;
use App\Models\DocumentField;
use App\Models\DocumentType;
use App\Models\RecoveryRequest;
use App\Support\ActivityLogger;
use App\Support\ApiResponse;
use App\Support\BlindIndex;
use App\Support\DocumentNumber;
use App\Support\Normalizer;
use Illuminate\Http\JsonResponse;

/**
 * «Procurar o meu documento»: pesquisa por tipo e número EXACTO, só para utilizadores autenticados.
 *
 * É a única pesquisa por dados do documento (não há pesquisa por nome). Usa o índice cego, por isso o número
 * nunca é decifrado nem guardado (nem sequer no registo de actividades: só se guarda quantos resultados houve).
 * Mostra apenas a vista pública do achado; os dados reais continuam protegidos pelas perguntas de verificação.
 */
class NumberSearchController extends Controller
{
    public function __invoke(SearchByNumberRequest $request): JsonResponse
    {
        $user = $request->user();
        $type = DocumentType::query()->with('fields')->findOrFail($request->validated('document_type_id'));

        $canonical = DocumentNumber::canonicalOrFail($type, $request->validated('number'), 'number');
        $hash = BlindIndex::hash(Normalizer::identifier($canonical));

        // O documento achado pelo próprio utilizador não aparece nos seus resultados.
        $found = Document::query()
            ->where('kind', DocumentKind::Found)
            ->whereIn('status', [DocumentStatus::Publicado->value, DocumentStatus::ComCorrespondencia->value])
            ->where('user_id', '!=', $user->id)
            ->where('document_type_id', $type->id)
            ->whereHas('fields', fn ($q) => $q->where('value_blind_index', $hash))
            ->with([
                'type', 'municipality', 'publicImage',
                'fields' => fn ($q) => $q->where('key', DocumentField::NAME_KEY),
            ])
            ->limit(5)
            ->get();

        // Só a contagem: nunca o número pesquisado.
        ActivityLogger::log('search.number', $type, ['results' => $found->count()], $user);

        $openRequests = RecoveryRequest::query()
            ->where('claimant_id', $user->id)
            ->whereIn('found_document_id', $found->pluck('id'))
            ->whereIn('status', array_map(fn (RecoveryStatus $s) => $s->value, RecoveryStatus::open()))
            ->pluck('public_code', 'found_document_id');

        // Se já pediu para ser avisado sobre este número, a interface não volta a oferecer o aviso.
        $alert = Document::query()
            ->where('user_id', $user->id)
            ->where('kind', DocumentKind::Lost)
            ->where('document_type_id', $type->id)
            ->whereNotIn('status', $this->finalStatuses())
            ->whereHas('fields', fn ($q) => $q->where('value_blind_index', $hash))
            ->value('public_code');

        return ApiResponse::success(
            $found->isEmpty()
                ? 'Não encontrámos nenhum documento com este número. Pode pedir para ser avisado se aparecer.'
                : 'Encontrámos um possível documento com este número.',
            [
                'results' => $found->map(fn (Document $d) => (new PublicDocumentResource($d))->resolve() + [
                    'my_request_code' => $openRequests[$d->id] ?? null,
                ])->values()->all(),
                'alert_code' => $alert,
            ]
        );
    }

    /** @return list<string> */
    private function finalStatuses(): array
    {
        return array_values(array_map(
            fn (DocumentStatus $s) => $s->value,
            array_filter(DocumentStatus::cases(), fn (DocumentStatus $s) => $s->isFinal())
        ));
    }
}
