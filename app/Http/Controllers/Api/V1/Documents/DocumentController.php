<?php

namespace App\Http\Controllers\Api\V1\Documents;

use App\Enums\DocumentKind;
use App\Enums\DocumentStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Documents\StoreDocumentRequest;
use App\Http\Requests\Documents\SubmitDocumentRequest;
use App\Http\Requests\Documents\UpdateDocumentRequest;
use App\Http\Requests\Documents\UploadImageRequest;
use App\Http\Resources\DocumentResource;
use App\Http\Resources\DocumentSummaryResource;
use App\Models\Document;
use App\Models\DocumentField;
use App\Services\DocumentService;
use App\Support\ActivityLogger;
use App\Support\ApiResponse;
use App\Support\Paginated;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class DocumentController extends Controller
{
    private const DETAIL_RELATIONS = ['type.fields', 'municipality', 'fields', 'originalImage'];

    public function __construct(private readonly DocumentService $documents) {}

    public function mine(Request $request): JsonResponse
    {
        $query = Document::query()
            ->where('user_id', $request->user()->id)
            ->with(['type', 'municipality', 'fields' => fn ($q) => $q->where('key', DocumentField::NAME_KEY)]);

        if ($kind = DocumentKind::tryFrom((string) $request->query('kind'))) {
            $query->where('kind', $kind);
        }
        if ($status = DocumentStatus::tryFrom((string) $request->query('status'))) {
            $query->where('status', $status);
        }

        return Paginated::response(
            'Registos obtidos com sucesso.',
            $query->latest()->paginate(Paginated::perPage($request, 10)),
            DocumentSummaryResource::class
        );
    }

    public function store(StoreDocumentRequest $request): JsonResponse
    {
        $document = $this->documents->createDraft($request->user(), $request->validated());

        return $this->respond('Registo criado com sucesso.', $document, 201);
    }

    public function show(Document $document): JsonResponse
    {
        Gate::authorize('view', $document);

        return $this->respond('Registo obtido com sucesso.', $document);
    }

    public function update(UpdateDocumentRequest $request, Document $document): JsonResponse
    {
        Gate::authorize('update', $document);

        $document = $this->documents->update($document, $request->validated());

        return $this->respond('Registo actualizado com sucesso.', $document);
    }

    public function destroy(Document $document): JsonResponse
    {
        Gate::authorize('delete', $document);

        $this->documents->delete($document);

        return ApiResponse::success('Registo eliminado com sucesso.');
    }

    public function submit(SubmitDocumentRequest $request, Document $document): JsonResponse
    {
        Gate::authorize('update', $document);

        $document = $this->documents->submit($document);

        return $this->respond('Registo submetido com sucesso.', $document);
    }

    public function uploadImage(UploadImageRequest $request, Document $document): JsonResponse
    {
        Gate::authorize('update', $document);

        $this->documents->attachImage($document, $request->file('image'));

        return $this->respond('Fotografia carregada com sucesso.', $document, 201);
    }

    /** Entrega a fotografia original. Nunca existe URL pública para este ficheiro. */
    public function image(Request $request, Document $document)
    {
        Gate::authorize('viewImage', $document);

        $image = $document->originalImage
            ?? throw ApiException::notFound('Este registo não tem fotografia.');

        if ($request->user()->id !== $document->user_id) {
            ActivityLogger::log('document.image_viewed', $document);
        }

        return Storage::disk($image->disk)->response($image->path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function respond(string $message, Document $document, int $status = 200): JsonResponse
    {
        $document->load(self::DETAIL_RELATIONS);

        return ApiResponse::success($message, ['document' => (new DocumentResource($document))->resolve()], $status);
    }
}
