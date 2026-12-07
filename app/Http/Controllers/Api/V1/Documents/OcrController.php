<?php

namespace App\Http\Controllers\Api\V1\Documents;

use App\Enums\OcrStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Documents\AcceptOcrRequest;
use App\Http\Requests\Documents\RunOcrRequest;
use App\Http\Resources\DocumentResource;
use App\Http\Resources\OcrProcessResource;
use App\Models\Document;
use App\Models\OcrProcess;
use App\Services\OcrPipeline;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class OcrController extends Controller
{
    public function run(RunOcrRequest $request, Document $document, OcrPipeline $pipeline): JsonResponse
    {
        Gate::authorize('update', $document);

        $process = $pipeline->run($document);

        $message = $process->status === OcrStatus::Falhado
            ? 'Não foi possível ler o documento automaticamente. Pode preencher os dados manualmente.'
            : 'Reconhecimento concluído. Reveja os dados antes de continuar.';

        return ApiResponse::success($message, ['process' => (new OcrProcessResource($process))->resolve()]);
    }

    public function show(Document $document): JsonResponse
    {
        Gate::authorize('viewImage', $document); // o resultado OCR é tão sensível como a fotografia

        return ApiResponse::success('Resultado obtido com sucesso.', [
            'process' => (new OcrProcessResource($this->latest($document)))->resolve(),
        ]);
    }

    public function accept(AcceptOcrRequest $request, Document $document, OcrPipeline $pipeline): JsonResponse
    {
        Gate::authorize('update', $document);

        $document = $pipeline->accept($document, $this->latest($document), $request->validated());
        $document->load(['type.fields', 'municipality', 'fields', 'originalImage']);

        return ApiResponse::success('Dados confirmados com sucesso.', [
            'document' => (new DocumentResource($document))->resolve(),
        ]);
    }

    private function latest(Document $document): OcrProcess
    {
        return OcrProcess::query()->where('document_id', $document->id)->latest('id')->first()
            ?? throw ApiException::notFound('Ainda não foi feito o reconhecimento deste registo.');
    }
}
