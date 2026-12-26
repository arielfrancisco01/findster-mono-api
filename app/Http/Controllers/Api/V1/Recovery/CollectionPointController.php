<?php

namespace App\Http\Controllers\Api\V1\Recovery;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Recovery\CollectionPointRequest;
use App\Http\Resources\CollectionPointResource;
use App\Models\CollectionPoint;
use App\Support\ActivityLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/** Pontos de recolha (permissão gerir_pontos_recolha). A lista pública está em GET /meta/collection-points. */
class CollectionPointController extends Controller
{
    public function index(): JsonResponse
    {
        $points = CollectionPoint::query()->with('municipality')->orderBy('name')->get();

        return ApiResponse::success('Pontos de recolha obtidos com sucesso.', [
            'collection_points' => CollectionPointResource::collection($points)->resolve(),
        ]);
    }

    public function store(CollectionPointRequest $request): JsonResponse
    {
        $point = CollectionPoint::create($request->validated());

        ActivityLogger::log('collection_point.created', $point);

        return ApiResponse::success('Ponto de recolha criado.', [
            'collection_point' => (new CollectionPointResource($point->load('municipality')))->resolve(),
        ], 201);
    }

    public function update(CollectionPointRequest $request, CollectionPoint $collectionPoint): JsonResponse
    {
        $collectionPoint->update($request->validated());

        ActivityLogger::log('collection_point.updated', $collectionPoint);

        return ApiResponse::success('Ponto de recolha actualizado.', [
            'collection_point' => (new CollectionPointResource($collectionPoint->load('municipality')))->resolve(),
        ]);
    }

    /** Só se elimina um ponto que nunca foi usado; os restantes desactivam-se. */
    public function destroy(CollectionPoint $collectionPoint): JsonResponse
    {
        if ($collectionPoint->recoveryRequests()->exists()) {
            throw ApiException::conflict('Este ponto já foi usado em pedidos. Desactive-o em vez de o eliminar.');
        }

        ActivityLogger::log('collection_point.deleted', $collectionPoint);
        $collectionPoint->delete();

        return ApiResponse::success('Ponto de recolha eliminado.');
    }
}
