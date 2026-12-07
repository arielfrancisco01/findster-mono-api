<?php

namespace App\Http\Controllers\Api\V1\Meta;

use App\Http\Controllers\Controller;
use App\Models\DocumentType;
use App\Models\Municipality;
use App\Support\ApiResponse;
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
                'fields' => $type->fields->map(fn ($f) => [
                    'key' => $f->key,
                    'label' => $f->label,
                    'kind' => $f->kind,
                    'required' => $f->is_required,
                    'identifier' => $f->is_identifier,
                ])->values()->all(),
            ])->values()->all();

        return ApiResponse::success('Tipos de documento obtidos com sucesso.', ['types' => $types]);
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
}
