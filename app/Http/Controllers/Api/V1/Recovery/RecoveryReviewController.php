<?php

namespace App\Http\Controllers\Api\V1\Recovery;

use App\Enums\RecoveryStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Recovery\ApproveRecoveryRequestRequest;
use App\Http\Requests\Recovery\RejectRecoveryRequestRequest;
use App\Http\Requests\Recovery\RequestInfoRequest;
use App\Http\Resources\RecoveryRequestStaffResource;
use App\Http\Resources\RecoveryRequestSummaryResource;
use App\Models\CollectionPoint;
use App\Models\RecoveryRequest;
use App\Services\Recovery\RecoveryService;
use App\Support\ActivityLogger;
use App\Support\ApiResponse;
use App\Support\Paginated;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Análise de pedidos pela equipa (permissão validar_pedidos). */
class RecoveryReviewController extends Controller
{
    public function __construct(private readonly RecoveryService $recovery) {}

    public function index(Request $request): JsonResponse
    {
        $status = RecoveryStatus::tryFrom((string) $request->query('status'));
        $code = trim((string) $request->query('code', ''));

        $query = RecoveryRequest::query()
            ->with(['foundDocument.type', 'claimant', 'reviewer', 'collectionPoint'])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($code !== '', fn ($q) => $q->where('public_code', $code))
            ->latest('id');

        return Paginated::response(
            'Pedidos obtidos com sucesso.',
            $query->paginate(Paginated::perPage($request, 15)),
            RecoveryRequestSummaryResource::class
        );
    }

    public function show(RecoveryRequest $recoveryRequest): JsonResponse
    {
        // Abrir um pedido mostra dados reais do achado: fica registado quem o fez.
        ActivityLogger::log('recovery.data_viewed', $recoveryRequest);

        return $this->respond('Pedido obtido com sucesso.', $recoveryRequest);
    }

    public function start(Request $request, RecoveryRequest $recoveryRequest): JsonResponse
    {
        $this->recovery->start($recoveryRequest, $request->user());

        return $this->respond('Análise iniciada.', $recoveryRequest);
    }

    public function requestInfo(RequestInfoRequest $request, RecoveryRequest $recoveryRequest): JsonResponse
    {
        $this->recovery->requestInfo($recoveryRequest, $request->user(), $request->validated('message'));

        return $this->respond('Informação pedida ao requerente.', $recoveryRequest);
    }

    public function approve(ApproveRecoveryRequestRequest $request, RecoveryRequest $recoveryRequest): JsonResponse
    {
        $point = CollectionPoint::query()->findOrFail($request->validated('collection_point_id'));

        $this->recovery->approve($recoveryRequest, $request->user(), $point, $request->validated('note'));

        return $this->respond('Pedido aprovado.', $recoveryRequest);
    }

    public function reject(RejectRecoveryRequestRequest $request, RecoveryRequest $recoveryRequest): JsonResponse
    {
        $this->recovery->reject($recoveryRequest, $request->user(), $request->validated('reason'));

        return $this->respond('Pedido rejeitado.', $recoveryRequest);
    }

    private function respond(string $message, RecoveryRequest $recovery): JsonResponse
    {
        $recovery = $recovery->fresh([
            'claimant', 'reviewer', 'collectionPoint.municipality', 'lostDocument', 'answers', 'events.user',
            'foundDocument.type.fields', 'foundDocument.municipality', 'foundDocument.fields', 'foundDocument.originalImage',
        ]);

        return ApiResponse::success($message, ['request' => (new RecoveryRequestStaffResource($recovery))->resolve()]);
    }
}
