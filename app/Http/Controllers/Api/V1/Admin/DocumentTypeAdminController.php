<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateDocumentTypeRequest;
use App\Http\Resources\AdminDocumentTypeResource;
use App\Models\DocumentType;
use App\Support\ActivityLogger;
use App\Support\ApiResponse;
use App\Support\DocumentNumber;
use Illuminate\Http\JsonResponse;

/**
 * Tipos de documento (só o Administrador): activar ou desactivar, mudar o nome e o formato do número.
 * Não se criam tipos novos aqui: um tipo novo precisa de marcadores e de um extractor para o OCR.
 */
class DocumentTypeAdminController extends Controller
{
    public function index(): JsonResponse
    {
        $types = DocumentType::query()->with('fields')->withCount(['questions', 'documents'])->orderBy('sort_order')->orderBy('id')->get();

        return ApiResponse::success('Tipos de documento obtidos com sucesso.', [
            'types' => AdminDocumentTypeResource::collection($types)->resolve(),
        ]);
    }

    public function update(UpdateDocumentTypeRequest $request, DocumentType $documentType): JsonResponse
    {
        $documentType->load('fields');
        $before = ['name' => $documentType->name, 'is_active' => $documentType->is_active, 'number_format' => DocumentNumber::format($documentType)];
        $changed = [];

        if ($request->has('is_active') && ! $request->boolean('is_active') && $documentType->is_active
            && ! DocumentType::query()->where('is_active', true)->whereKeyNot($documentType->id)->exists()) {
            throw ApiException::conflict('Tem de existir pelo menos um tipo de documento activo.');
        }

        $documentType->fill($request->safe()->only(['name', 'is_active']))->save();

        if ($request->has('number_format')) {
            $format = $request->input('number_format');
            $updates = [];

            if (array_key_exists('pattern', $format)) {
                $updates['value_pattern'] = $format['pattern'];
            }

            // Vazio apaga o valor próprio do tipo e volta a valer o que está em config/document_numbers.php.
            foreach (['example' => 'value_example', 'hint' => 'value_hint'] as $key => $column) {
                if (array_key_exists($key, $format)) {
                    $updates[$column] = ($format[$key] === null || $format[$key] === '') ? null : $format[$key];
                }
            }

            $documentType->fields->firstWhere('is_identifier', true)->update($updates);
        }

        $documentType->unsetRelation('fields')->load('fields');
        $after = ['name' => $documentType->name, 'is_active' => $documentType->is_active, 'number_format' => DocumentNumber::format($documentType)];

        foreach (['name', 'is_active', 'number_format'] as $key) {
            if ($before[$key] !== $after[$key]) {
                $changed[$key] = ['before' => $before[$key], 'after' => $after[$key]];
            }
        }

        if ($changed !== []) {
            ActivityLogger::log('document_type.updated', $documentType, ['changed' => $changed]);
        }

        $documentType->loadCount(['questions', 'documents']);

        return ApiResponse::success('Tipo de documento actualizado.', [
            'type' => (new AdminDocumentTypeResource($documentType))->resolve(),
        ]);
    }
}
