<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\MatchClassification;
use App\Enums\MatchStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\AdminMatchResource;
use App\Models\DocumentMatch;
use App\Support\Paginated;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Correspondências entre perdidos e achados, com pontuação e sinais (permissão analisar_documentos). */
class MatchAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $classification = MatchClassification::tryFrom((string) $request->query('classification'));
        $status = MatchStatus::tryFrom((string) $request->query('status'));

        $query = DocumentMatch::query()
            ->with(['lostDocument', 'foundDocument.type'])
            ->when($classification, fn ($q) => $q->where('classification', $classification))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderByDesc('score')
            ->orderByDesc('id');

        return Paginated::response(
            'Correspondências obtidas com sucesso.',
            $query->paginate(Paginated::perPage($request, 15)),
            AdminMatchResource::class
        );
    }
}
