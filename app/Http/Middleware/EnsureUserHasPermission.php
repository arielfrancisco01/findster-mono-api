<?php

namespace App\Http\Middleware;

use App\Enums\Permission;
use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Uso: ->middleware('permission:validar_pedidos')
 * O Administrador passa sempre; o Operador depende das permissões que lhe foram atribuídas.
 */
class EnsureUserHasPermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();
        $enum = Permission::tryFrom($permission);

        if (! $user || ! $enum || ! $user->hasPermission($enum)) {
            return ApiResponse::error('Não tem permissão para executar esta operação.', 403);
        }

        return $next($request);
    }
}
