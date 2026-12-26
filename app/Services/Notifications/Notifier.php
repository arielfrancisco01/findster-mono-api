<?php

namespace App\Services\Notifications;

use App\Enums\NotificationType;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\EmailDelivery;
use App\Models\User;
use App\Notifications\AppNotification;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Cria as notificações: uma interna (aparece na plataforma) e, nos tipos de cidadão, um email na caixa de saída
 * (enviado depois pelo comando agendado). Uma falha aqui NUNCA pode impedir a operação que a originou (aprovar um
 * pedido, publicar um achado...): é registada e segue-se em frente.
 */
class Notifier
{
    public function __construct(private readonly NotificationCatalog $catalog) {}

    /**
     * @param  User|iterable<User>|null  $users
     * @param  array<string, scalar|null>  $params  só códigos e datas
     */
    public function notify(User|iterable|null $users, NotificationType $type, array $params = []): void
    {
        foreach ($this->toList($users) as $user) {
            try {
                $this->send($user, $type, $params);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * Equipa activa com uma permissão (os administradores têm todas).
     *
     * @return Collection<int, User>
     */
    public function staffWith(Permission $permission): Collection
    {
        return User::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q
                ->where('role', UserRole::Administrador)
                ->orWhere(fn ($w) => $w->where('role', UserRole::Operador)->whereJsonContains('permissions', $permission->value)))
            ->get();
    }

    private function send(User $user, NotificationType $type, array $params): void
    {
        if (! $user->is_active) {
            return;
        }

        $rendered = $this->catalog->render($type, $params);

        $user->notify(new AppNotification($type, $params, $rendered));

        if ($type->sendsEmail() && $user->notify_by_email && $user->email) {
            EmailDelivery::create([
                'user_id' => $user->id,
                'type' => $type->value,
                'subject' => $rendered['title'],
                'body' => $rendered['body'],
                'action_url' => $rendered['url'],
                'status' => EmailDelivery::PENDING,
                'next_attempt_at' => now(),
            ]);
        }
    }

    /** @return list<User> */
    private function toList(User|iterable|null $users): array
    {
        return match (true) {
            $users === null => [],
            $users instanceof User => [$users],
            default => collect($users)->filter()->unique('id')->values()->all(),
        };
    }
}
