<?php

namespace App\Http\Controllers\Api\V1\Recovery;

use App\Enums\RecoveryStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Recovery\CompleteDeliveryRequest;
use App\Http\Resources\DeliveryResource;
use App\Models\DocumentField;
use App\Models\RecoveryRequest;
use App\Services\Recovery\RecoveryService;
use App\Support\ApiResponse;
use App\Support\Paginated;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Entregas no balcão (permissão confirmar_entregas). */
class DeliveryController extends Controller
{
    public function __construct(private readonly RecoveryService $recovery) {}

    /** Pedidos aprovados à espera de levantamento (filtrável por ponto de recolha). */
    public function index(Request $request): JsonResponse
    {
        $query = RecoveryRequest::query()
            ->where('status', RecoveryStatus::Aprovado)
            ->when($request->query('collection_point_id'), fn ($q, $id) => $q->where('collection_point_id', (int) $id))
            ->with($this->relations())
            ->orderBy('collect_until');

        return Paginated::response(
            'Entregas pendentes obtidas com sucesso.',
            $query->paginate(Paginated::perPage($request, 15)),
            DeliveryResource::class
        );
    }

    public function show(RecoveryRequest $recoveryRequest): JsonResponse
    {
        return ApiResponse::success('Entrega obtida com sucesso.', [
            'delivery' => (new DeliveryResource($recoveryRequest->load($this->relations())))->resolve(),
        ]);
    }

    public function complete(CompleteDeliveryRequest $request, RecoveryRequest $recoveryRequest): JsonResponse
    {
        $this->recovery->complete($recoveryRequest, $request->user(), $request->validated('note'));

        return ApiResponse::success('Entrega registada. Documento devolvido.', [
            'delivery' => (new DeliveryResource($recoveryRequest->fresh($this->relations())))->resolve(),
        ]);
    }

    private function relations(): array
    {
        return [
            'claimant',
            'collectionPoint.municipality',
            'foundDocument.type',
            'foundDocument.fields' => fn ($q) => $q->where('key', DocumentField::NAME_KEY),
        ];
    }
}
