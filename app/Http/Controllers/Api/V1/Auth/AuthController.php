<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(RegisterRequest $request): JsonResponse
    {
        if ($missing = $this->requireSession($request)) {
            return $missing;
        }

        $user = User::create([
            'name' => $request->validated('name'),
            'email' => $request->validated('email'),
            'password' => $request->validated('password'),
            'role' => UserRole::Cidadao,
            'is_active' => true,
            'terms_accepted_at' => now(),
        ]);

        event(new Registered($user));

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return ApiResponse::success(
            'Conta criada com sucesso.',
            ['user' => (new UserResource($user))->resolve()],
            201
        );
    }

    public function login(LoginRequest $request): JsonResponse
    {
        if ($missing = $this->requireSession($request)) {
            return $missing;
        }

        $credentials = $request->only('email', 'password');

        if (! Auth::guard('web')->attempt($credentials, $request->boolean('remember'))) {
            throw ValidationException::withMessages([
                'email' => ['Email ou palavra-passe incorrectos.'],
            ]);
        }

        $user = Auth::guard('web')->user();

        if (! $user->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return ApiResponse::error('A sua conta encontra-se suspensa.', 403);
        }

        $request->session()->regenerate();

        return ApiResponse::success(
            'Sessão iniciada com sucesso.',
            ['user' => (new UserResource($user))->resolve()]
        );
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return ApiResponse::success('Sessão terminada com sucesso.');
    }

    /**
     * A autenticação por cookie só funciona em pedidos "stateful" (com sessão),
     * ou seja, vindos do domínio do frontend (cabeçalho Origin/Referer).
     */
    private function requireSession(Request $request): ?JsonResponse
    {
        if ($request->hasSession()) {
            return null;
        }

        return ApiResponse::error(
            'Este pedido tem de ser feito a partir da aplicação Findster (sessão em falta).',
            400
        );
    }
}
