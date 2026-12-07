<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Uso: ->middleware('role:administrador,operador')
 * Verifica no backend o perfil do utilizador autenticado e se a conta está activa.
 */
class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            return ApiResponse::error('Sessão inválida ou expirada. Inicie sessão novamente.', 401);
        }

        if (! $user->is_active) {
            return ApiResponse::error('A sua conta encontra-se suspensa.', 403);
        }

        if (! in_array($user->role->value, $roles, true)) {
            return ApiResponse::error('Não tem permissão para aceder a este recurso.', 403);
        }

        return $next($request);
    }
}
