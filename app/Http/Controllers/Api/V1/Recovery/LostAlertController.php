<?php

namespace App\Http\Controllers\Api\V1\Recovery;

use App\Enums\DocumentStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Recovery\StoreLostAlertRequest;
use App\Http\Resources\DocumentResource;
use App\Models\Document;
use App\Models\DocumentType;
use App\Services\DocumentService;
use App\Support\ApiResponse;
use App\Support\BlindIndex;
use App\Support\DocumentNumber;
use App\Support\Normalizer;
use Illuminate\Http\JsonResponse;
use Throwable;

/**
 * «Avisar-me se aparecer»: regista um perdido de uma só vez (tipo, número e nome obrigatórios; data e zona
 * opcionais) e publica-o. A correspondência faz-se por número exacto quando o achado for publicado.
 */
class LostAlertController extends Controller
{
    public function __construct(private readonly DocumentService $documents) {}

    public function store(StoreLostAlertRequest $request): JsonResponse
    {
        $user = $request->user();
        $type = DocumentType::query()->with('fields')->findOrFail($request->validated('document_type_id'));
        $canonical = DocumentNumber::canonicalOrFail($type, $request->validated('number'), 'number');
        $hash = BlindIndex::hash(Normalizer::identifier($canonical));

        $existing = Document::query()
            ->where('user_id', $user->id)
            ->where('kind', 'lost')
            ->where('document_type_id', $type->id)
            ->whereNotIn('status', array_map(fn (DocumentStatus $s) => $s->value, array_filter(DocumentStatus::cases(), fn ($s) => $s->isFinal())))
            ->whereHas('fields', fn ($q) => $q->where('value_blind_index', $hash))
            ->first();

        if ($existing !== null) {
            throw ApiException::conflict("Já tem um aviso activo para este documento ({$existing->public_code}).");
        }

        $document = $this->documents->createDraft($user, ['kind' => 'lost', 'document_type_id' => $type->id]);

        try {
            $this->documents->update($document, [
                'event_date' => $request->validated('event_date'),
                'municipality_id' => $request->validated('municipality_id'),
                'neighbourhood' => $request->validated('neighbourhood'),
                'landmark' => $request->validated('landmark'),
                'description' => $request->validated('description'),
                'fields' => ['nome' => $request->validated('name'), 'numero' => $canonical],
            ]);

            $document = $this->documents->submit($document);
        } catch (Throwable $e) {
            // Não deixa rascunhos órfãos se alguma coisa falhar (ex.: descrição com dados pessoais).
            $this->documents->delete($document);

            throw $e;
        }

        $document->load(['type.fields', 'fields', 'municipality', 'originalImage', 'publicImage']);

        return ApiResponse::success(
            'Aviso registado. Vamos avisá-lo se este documento aparecer.',
            [
                'document' => (new DocumentResource($document))->resolve(),
                'has_match' => $document->lostMatches()->exists(),
            ],
            201
        );
    }
}
