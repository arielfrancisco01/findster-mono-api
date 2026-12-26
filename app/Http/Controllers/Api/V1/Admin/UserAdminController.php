<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Http\Resources\AdminUserResource;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\ApiResponse;
use App\Support\Paginated;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Gestão de utilizadores (só o perfil Administrador): perfil, permissões e conta activa. */
class UserAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $role = UserRole::tryFrom((string) $request->query('role'));
        $search = trim((string) $request->query('q', ''));
        $active = $request->query('is_active');

        $query = User::query()
            ->withCount(['documents', 'recoveryRequests'])
            ->when($role, fn ($q) => $q->where('role', $role))
            ->when(in_array($active, ['0', '1', 0, 1, true, false], true), fn ($q) => $q->where('is_active', (bool) $active))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';
                $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like));
            })
            ->orderBy('name');

        return Paginated::response(
            'Utilizadores obtidos com sucesso.',
            $query->paginate(Paginated::perPage($request, 20)),
            AdminUserResource::class
        );
    }

    public function show(User $user): JsonResponse
    {
        return $this->respond('Utilizador obtido com sucesso.', $user);
    }

    /** Lista de permissões possíveis (para o ecrã de edição). */
    public function permissions(): JsonResponse
    {
        return ApiResponse::success('Permissões obtidas com sucesso.', [
            'permissions' => array_map(fn (Permission $p) => ['value' => $p->value, 'label' => $p->label()], Permission::cases()),
        ]);
    }

    public function update(UpdateUserRequest $request, User $user): JsonResponse
    {
        $actor = $request->user();
        $data = $request->validated();

        $role = isset($data['role']) ? UserRole::from($data['role']) : $user->role;
        $active = $data['is_active'] ?? $user->is_active;

        $changesRole = $role !== $user->role;
        $suspends = $user->is_active && ! $active;

        // Ninguém altera o próprio perfil nem se suspende a si mesmo (ficava sem acesso ao painel). Como quem chega
        // aqui é sempre um administrador activo, nunca se fica sem administradores.
        if ($actor->id === $user->id && ($changesRole || $suspends)) {
            throw ApiException::conflict('Não pode alterar o seu próprio perfil nem suspender a sua conta.');
        }

        // As permissões só fazem sentido num operador (o administrador tem todas, o cidadão nenhuma).
        $permissions = $role === UserRole::Operador
            ? array_values(array_unique($data['permissions'] ?? ($changesRole ? [] : ($user->permissions ?? []))))
            : [];

        $before = ['role' => $user->role->value, 'permissions' => $user->permissions ?? [], 'is_active' => $user->is_active];

        $user->forceFill(['role' => $role, 'permissions' => $permissions, 'is_active' => $active])->save();

        if ($suspends) {
            $this->revokeAccess($user);
        }

        // Só perfil, permissões e estado da conta: nunca dados pessoais.
        ActivityLogger::log('user.updated', $user, [
            'before' => $before,
            'after' => ['role' => $role->value, 'permissions' => $permissions, 'is_active' => $active],
        ], $actor);

        return $this->respond('Utilizador actualizado.', $user);
    }

    /** Uma conta suspensa perde logo as sessões e os tokens que já tinha. */
    private function revokeAccess(User $user): void
    {
        $user->tokens()->delete();

        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }
    }

    private function respond(string $message, User $user): JsonResponse
    {
        $user = User::query()->withCount(['documents', 'recoveryRequests'])->findOrFail($user->id);

        return ApiResponse::success($message, ['user' => (new AdminUserResource($user))->resolve()]);
    }
}
