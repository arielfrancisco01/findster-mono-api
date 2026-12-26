<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\DocumentKind;
use App\Enums\DocumentStatus;
use App\Enums\MatchStatus;
use App\Enums\Permission;
use App\Enums\RecoveryStatus;
use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\DocumentMatch;
use App\Models\RecoveryRequest;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Painel inicial: só mostra os números do que a pessoa tem permissão para tratar. */
class SummaryController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = [];

        if ($user->hasPermission(Permission::AnalisarDocumentos)) {
            $data['documents'] = [
                'awaiting_verification' => Document::where('kind', DocumentKind::Found)->where('status', DocumentStatus::EmVerificacao)->count(),
                'published' => Document::where('status', DocumentStatus::Publicado)->count(),
                'with_match' => Document::where('status', DocumentStatus::ComCorrespondencia)->count(),
                'active_matches' => DocumentMatch::where('status', MatchStatus::Ativa)->count(),
            ];
        }

        if ($user->hasPermission(Permission::ValidarPedidos)) {
            $data['recovery_requests'] = [
                'pending' => RecoveryRequest::where('status', RecoveryStatus::Pendente)->count(),
                'in_analysis' => RecoveryRequest::where('status', RecoveryStatus::EmAnalise)->count(),
                'awaiting_information' => RecoveryRequest::where('status', RecoveryStatus::AguardaInformacao)->count(),
            ];
        }

        if ($user->hasPermission(Permission::ConfirmarEntregas)) {
            $data['deliveries'] = ['awaiting_pickup' => RecoveryRequest::where('status', RecoveryStatus::Aprovado)->count()];
        }

        return ApiResponse::success('Resumo obtido com sucesso.', ['summary' => $data]);
    }
}
