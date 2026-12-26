<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateSettingsRequest;
use App\Support\ActivityLogger;
use App\Support\ApiResponse;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Definições alteráveis no painel (só o Administrador). Ver config/settings.php para o que se expõe e porquê. */
class SettingsController extends Controller
{
    public function __construct(private readonly Settings $settings) {}

    public function index(): JsonResponse
    {
        return ApiResponse::success('Definições obtidas com sucesso.', ['groups' => $this->settings->grouped()]);
    }

    public function update(UpdateSettingsRequest $request): JsonResponse
    {
        $changed = $this->settings->update($request->validated('values'), $request->user());

        // As definições não são dados pessoais: guardam-se os valores de antes e de depois.
        if ($changed !== []) {
            ActivityLogger::log('settings.updated', null, ['changed' => $changed], $request->user());
        }

        return ApiResponse::success(
            $changed === [] ? 'Nada mudou: os valores já eram esses.' : 'Definições actualizadas.',
            ['changed' => array_keys($changed), 'groups' => $this->settings->grouped()]
        );
    }

    /** Repõe os valores por omissão: de todas as definições, ou só das indicadas em `keys`. */
    public function reset(Request $request): JsonResponse
    {
        $keys = $request->validate(['keys' => ['sometimes', 'array'], 'keys.*' => ['string']])['keys'] ?? null;

        $changed = $this->settings->reset($keys, $request->user());

        if ($changed !== []) {
            ActivityLogger::log('settings.reset', null, ['changed' => $changed], $request->user());
        }

        return ApiResponse::success('Valores por omissão repostos.', ['changed' => array_keys($changed), 'groups' => $this->settings->grouped()]);
    }
}
