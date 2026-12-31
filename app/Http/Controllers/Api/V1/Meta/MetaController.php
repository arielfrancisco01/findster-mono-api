<?php

namespace App\Http\Controllers\Api\V1\Meta;

use App\Http\Controllers\Controller;
use App\Http\Resources\CollectionPointResource;
use App\Models\CollectionPoint;
use App\Models\DocumentType;
use App\Models\Municipality;
use App\Support\ApiResponse;
use App\Support\DocumentNumber;
use Illuminate\Http\JsonResponse;

class MetaController extends Controller
{
    public function documentTypes(): JsonResponse
    {
        $types = DocumentType::query()
            ->where('is_active', true)
            ->with('fields')
            ->orderBy('sort_order')
            ->get()
            ->map(fn (DocumentType $type) => [
                'id' => $type->id,
                'slug' => $type->slug,
                'name' => $type->name,
                // Para a interface mostrar o exemplo e validar o número. O padrão aplica-se ao valor em
                // maiúsculas e sem espaços nem hífenes.
                'number_format' => (fn (array $f) => [
                    'example' => $f['example'], 'hint' => $f['hint'], 'pattern' => $f['pattern'], 'hyphen' => $f['hyphen'],
                ])(DocumentNumber::format($type)),
                'fields' => $type->fields->map(fn ($f) => [
                    'key' => $f->key,
                    'label' => $f->label,
                    'kind' => $f->kind,
                    'required' => $f->is_required,
                    'identifier' => $f->is_identifier,
                ])->values()->all(),
            ])->values()->all();

        return ApiResponse::success('Tipos de documento obtidos com sucesso.', [
            'types' => $types,
            // A interface avisa quem regista de que o achado vai precisar de validação.
            'review_unrecognised_type' => (bool) config('ocr.review_unrecognised_type'),
        ]);
    }

    public function municipalities(): JsonResponse
    {
        $items = Municipality::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($m) => ['id' => $m->id, 'name' => $m->name])
            ->values()
            ->all();

        return ApiResponse::success('Municípios obtidos com sucesso.', ['municipalities' => $items]);
    }

    /** Onde se levantam os documentos devolvidos (só os pontos activos). */
    public function collectionPoints(): JsonResponse
    {
        $points = CollectionPoint::query()->where('is_active', true)->with('municipality')->orderBy('name')->get();

        return ApiResponse::success('Pontos de recolha obtidos com sucesso.', [
            'collection_points' => CollectionPointResource::collection($points)->resolve(),
        ]);
    }
}
