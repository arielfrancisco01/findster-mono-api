<?php

namespace App\Http\Controllers\Api\V1\Documents;

use App\Enums\MatchStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\MatchResource;
use App\Models\Document;
use App\Models\DocumentField;
use App\Models\DocumentMatch;
use App\Services\Matching\MatchingService;
use App\Support\ApiResponse;
use App\Support\Paginated;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MatchController extends Controller
{
    public function __construct(private readonly MatchingService $matching) {}

    /** Todas as correspondências activas dos perdidos do utilizador. */
    public function mine(Request $request): JsonResponse
    {
        $query = $this->visibleMatches()
            ->whereHas('lostDocument', fn (Builder $q) => $q->where('user_id', $request->user()->id));

        return $this->paginated($request, $query);
    }

    /** Correspondências de um registo perdido do utilizador. */
    public function forDocument(Request $request, Document $document): JsonResponse
    {
        Gate::authorize('viewMatches', $document);

        return $this->paginated($request, $this->visibleMatches()->where('lost_document_id', $document->id));
    }

    public function dismiss(DocumentMatch $documentMatch): JsonResponse
    {
        Gate::authorize('dismiss', $documentMatch);

        $this->matching->dismiss($documentMatch);

        return ApiResponse::success('Correspondência descartada.');
    }

    /** Só correspondências activas cujo achado continua visível na área pública. */
    private function visibleMatches(): Builder
    {
        return DocumentMatch::query()
            ->where('status', MatchStatus::Ativa)
            ->whereHas('foundDocument', fn (Builder $q) => $q->publiclyVisible())
            ->with([
                'lostDocument',
                // Do achado só se carrega o nome (para o mascarar), tal como na área pública.
                'foundDocument.type',
                'foundDocument.municipality',
                'foundDocument.publicImage', // imagem derivada (dados ocultados); a original nunca sai daqui
                'foundDocument.fields' => fn ($q) => $q->where('key', DocumentField::NAME_KEY),
            ]);
    }

    private function paginated(Request $request, Builder $query): JsonResponse
    {
        // As mais fortes primeiro (a classe tem ordem alfabética diferente da força, por isso usa-se a pontuação).
        return Paginated::response(
            'Correspondências obtidas com sucesso.',
            $query->orderByDesc('score')->orderByDesc('id')->paginate(Paginated::perPage($request, 10)),
            MatchResource::class
        );
    }
}
