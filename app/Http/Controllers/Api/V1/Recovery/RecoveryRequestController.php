<?php

namespace App\Http\Controllers\Api\V1\Recovery;

use App\Enums\DocumentKind;
use App\Enums\DocumentStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Recovery\RespondRecoveryRequestRequest;
use App\Http\Requests\Recovery\StoreRecoveryRequestRequest;
use App\Http\Resources\RecoveryRequestResource;
use App\Models\Document;
use App\Models\DocumentField;
use App\Models\RecoveryRequest;
use App\Services\Recovery\RecoveryService;
use App\Support\ApiResponse;
use App\Support\Paginated;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Pedidos de recuperação vistos pelo requerente (cidadão). */
class RecoveryRequestController extends Controller
{
    public function __construct(private readonly RecoveryService $recovery) {}

    /** Perguntas de verificação do tipo de documento do achado. */
    public function questions(string $code): JsonResponse
    {
        $found = $this->availableFound($code);

        return ApiResponse::success('Perguntas de verificação obtidas com sucesso.', [
            'found_code' => $found->public_code,
            'questions' => $this->recovery->questionsFor($found)
                ->map(fn ($q) => ['id' => $q->id, 'question' => $q->question])->values()->all(),
        ]);
    }

    public function store(StoreRecoveryRequestRequest $request): JsonResponse
    {
        $user = $request->user();
        $found = $this->availableFound($request->validated('found_code'));

        $lost = null;

        if ($request->filled('lost_code')) {
            $lost = Document::query()
                ->where('public_code', $request->validated('lost_code'))
                ->where('user_id', $user->id)
                ->first();

            if ($lost === null) {
                throw new ApiException('O registo de perda indicado não é seu ou não é do mesmo tipo de documento.', 422, [
                    'lost_code' => ['Indique um registo de perda seu e do mesmo tipo de documento.'],
                ]);
            }
        }

        $recovery = $this->recovery->create(
            $user, $found, $request->validated('answers'), $lost, $request->validated('message')
        );

        return ApiResponse::success(
            'Pedido de recuperação submetido. A equipa vai analisá-lo.',
            ['request' => $this->present($recovery)],
            201
        );
    }

    public function mine(Request $request): JsonResponse
    {
        $query = RecoveryRequest::query()
            ->where('claimant_id', $request->user()->id)
            ->with($this->relations())
            ->latest('id');

        return Paginated::response(
            'Pedidos obtidos com sucesso.',
            $query->paginate(Paginated::perPage($request, 10)),
            RecoveryRequestResource::class
        );
    }

    public function show(RecoveryRequest $recoveryRequest): JsonResponse
    {
        Gate::authorize('manage', $recoveryRequest);

        return ApiResponse::success('Pedido obtido com sucesso.', ['request' => $this->present($recoveryRequest)]);
    }

    /** Resposta ao pedido de informação da equipa. */
    public function respond(RespondRecoveryRequestRequest $request, RecoveryRequest $recoveryRequest): JsonResponse
    {
        $this->recovery->provideInfo($recoveryRequest, $request->user(), $request->validated('message'));

        return ApiResponse::success('Informação enviada. A equipa vai continuar a análise.', [
            'request' => $this->present($recoveryRequest),
        ]);
    }

    public function cancel(Request $request, RecoveryRequest $recoveryRequest): JsonResponse
    {
        Gate::authorize('manage', $recoveryRequest);

        $this->recovery->cancel($recoveryRequest, $request->user());

        return ApiResponse::success('Pedido cancelado.', ['request' => $this->present($recoveryRequest)]);
    }

    /** Achado visível e ainda disponível (publicado ou com correspondência). */
    private function availableFound(string $code): Document
    {
        return Document::query()
            ->where('public_code', $code)
            ->where('kind', DocumentKind::Found)
            ->whereIn('status', [DocumentStatus::Publicado->value, DocumentStatus::ComCorrespondencia->value])
            ->firstOrFail();
    }

    private function present(RecoveryRequest $recovery): array
    {
        return (new RecoveryRequestResource($recovery->fresh($this->relations())))->resolve();
    }

    /** Do achado só se carrega o nome (para o mascarar) e a imagem pública. */
    private function relations(): array
    {
        return [
            'foundDocument.type',
            'foundDocument.municipality',
            'foundDocument.publicImage',
            'foundDocument.fields' => fn ($q) => $q->where('key', DocumentField::NAME_KEY),
            'lostDocument',
            'collectionPoint.municipality',
            'answers',
            'events',
        ];
    }
}
