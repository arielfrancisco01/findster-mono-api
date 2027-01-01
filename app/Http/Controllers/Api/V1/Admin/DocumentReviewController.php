<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Services\DocumentService;
use App\Enums\DocumentKind;
use App\Enums\DocumentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RejectDocumentRequest;
use App\Http\Requests\Admin\UpdateDocumentDataRequest;
use App\Http\Resources\AdminDocumentSummaryResource;
use App\Http\Resources\DocumentResource;
use App\Models\Document;
use App\Models\RecoveryRequest;
use App\Services\Review\DocumentReviewService;
use App\Support\ActivityLogger;
use App\Support\ApiResponse;
use App\Support\Paginated;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Documentos vistos pela equipa (permissão analisar_documentos): fila de verificação, correcção, aprovação e rejeição. */
class DocumentReviewController extends Controller
{
    private const DETAIL = ['type.fields', 'fields', 'municipality', 'originalImage', 'publicImage', 'user', 'reviewer'];

    public function __construct(private readonly DocumentReviewService $review) {}

    /** Filtros: status, kind, q (código). Sem filtros, mostra primeiro o que espera revisão. */
    public function index(Request $request): JsonResponse
    {
        $status = DocumentStatus::tryFrom((string) $request->query('status'));
        $kind = DocumentKind::tryFrom((string) $request->query('kind'));
        $code = trim((string) $request->query('q', ''));

        $query = Document::query()
            ->with(['type', 'user', 'municipality', 'publicImage'])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($kind, fn ($q) => $q->where('kind', $kind))
            ->when($code !== '', fn ($q) => $q->where('public_code', 'like', '%'.str_replace(['%', '_'], ['\\%', '\\_'], $code).'%'))
            // Os que esperam revisão primeiro, depois os mais recentes.
            ->orderByRaw('case when status = ? then 0 else 1 end', [DocumentStatus::EmVerificacao->value])
            ->latest('id');

        return Paginated::response(
            'Documentos obtidos com sucesso.',
            $query->paginate(Paginated::perPage($request, 15)),
            AdminDocumentSummaryResource::class
        );
    }

    public function show(Document $document): JsonResponse
    {
        // Abrir um documento mostra os dados reais: fica registado quem o fez.
        ActivityLogger::log('document.data_viewed', $document);

        return $this->respond('Documento obtido com sucesso.', $document);
    }

    public function updateData(UpdateDocumentDataRequest $request, Document $document): JsonResponse
    {
        $this->review->updateData($document, $request->user(), $request->validated('fields') ?? [],
            $request->filled('document_type_id') ? (int) $request->validated('document_type_id') : null);

        return $this->respond('Dados corrigidos.', $document);
    }

    public function approve(Request $request, Document $document): JsonResponse
    {
        $this->review->approve($document, $request->user());

        return $this->respond('Achado aprovado e publicado.', $document);
    }

    public function reject(RejectDocumentRequest $request, Document $document): JsonResponse
    {
        $this->review->reject($document, $request->user(), $request->validated('reason'));

        return $this->respond('Achado rejeitado.', $document);
    }

    private function respond(string $message, Document $document): JsonResponse
    {
        $document = $document->fresh(self::DETAIL);

        return ApiResponse::success($message, [
            'document' => (new DocumentResource($document))->resolve(),
            'owner' => ['name' => $document->user->name, 'email' => $document->user->email, 'phone' => $document->user->phone],
            'has_public_image' => $document->publicImage !== null,
            // Falso = o OCR não confirmou o tipo na fotografia: a equipa deve olhar para ela com atenção.
            'type_recognised' => $document->originalImage
                ? app(DocumentService::class)->typeRecognised($document)
                : null,
            // A fotografia original só sai pela rota protegida (permissão de análise).
            'original_image_path' => $document->originalImage ? "/api/v1/documents/{$document->public_code}/image" : null,
            'review' => $document->reviewed_at ? [
                'by' => $document->reviewer?->name,
                'at' => $document->reviewed_at->toIso8601String(),
                'note' => $document->review_note,
            ] : null,
            'recovery_requests' => RecoveryRequest::query()
                ->where('found_document_id', $document->id)
                ->latest('id')
                ->get(['public_code', 'status'])
                ->map(fn ($r) => ['code' => $r->public_code, 'status' => $r->status->value])
                ->all(),
        ]);
    }
}
