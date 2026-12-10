<?php

namespace App\Http\Controllers\Api\V1\Documents;

use App\Enums\DocumentKind;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\PublicDocumentResource;
use App\Models\Document;
use App\Models\DocumentField;
use App\Support\ApiResponse;
use App\Support\Paginated;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PublicDocumentController extends Controller
{
    public function foundIndex(Request $request): JsonResponse
    {
        return $this->index($request, DocumentKind::Found);
    }

    public function lostIndex(Request $request): JsonResponse
    {
        return $this->index($request, DocumentKind::Lost);
    }

    public function foundShow(string $code): JsonResponse
    {
        $document = $this->baseQuery(DocumentKind::Found)->where('public_code', $code)->firstOrFail();

        return ApiResponse::success('Registo obtido com sucesso.', [
            'document' => (new PublicDocumentResource($document))->resolve(),
        ]);
    }

    /** Entrega a imagem pública (já com os dados ocultados). A original nunca passa por aqui. */
    public function foundImage(string $code)
    {
        $document = $this->baseQuery(DocumentKind::Found)->where('public_code', $code)->firstOrFail();

        $image = $document->publicImage
            ?? throw ApiException::notFound('Este registo não tem imagem pública.');

        return Storage::disk($image->disk)->response($image->path, null, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'public, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function index(Request $request, DocumentKind $kind): JsonResponse
    {
        $query = $this->baseQuery($kind);

        // Pesquisa livre por tipo, município, bairro e ponto de referência.
        // Não se pesquisa por nome nem número: isso permitiria confirmar a existência de uma pessoa.
        foreach (preg_split('/\s+/', trim((string) $request->query('q')), -1, PREG_SPLIT_NO_EMPTY) as $term) {
            $like = '%'.addcslashes($term, '%_\\').'%';

            $query->where(function (Builder $w) use ($like) {
                $w->where('neighbourhood', 'like', $like)
                    ->orWhere('landmark', 'like', $like)
                    ->orWhereHas('type', fn ($t) => $t->where('name', 'like', $like))
                    ->orWhereHas('municipality', fn ($m) => $m->where('name', 'like', $like));
            });
        }

        if ($type = $request->query('type')) {
            $query->whereHas('type', fn ($t) => $t->where('slug', $type));
        }
        if ($municipality = $request->query('municipality_id')) {
            $query->where('municipality_id', (int) $municipality);
        }

        return Paginated::response(
            'Registos obtidos com sucesso.',
            $query->latest('published_at')->paginate(Paginated::perPage($request)),
            PublicDocumentResource::class
        );
    }

    private function baseQuery(DocumentKind $kind): Builder
    {
        return Document::query()
            ->where('kind', $kind)
            ->publiclyVisible()
            // Só o nome é carregado (para o mascarar); números e restantes campos não saem da base de dados.
            ->with(['type', 'municipality', 'publicImage', 'fields' => fn ($q) => $q->where('key', DocumentField::NAME_KEY)]);
    }
}
