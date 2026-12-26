<?php

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Services\Notifications\Notifier;
use Illuminate\Notifications\Notification;

/** Notificação interna (aparece na plataforma). O email vai pela caixa de saída, ver {@see Notifier}. */
class AppNotification extends Notification
{
    /**
     * @param  array{title: string, body: string, url: string|null}  $rendered
     * @param  array<string, scalar|null>  $params  só códigos e datas
     */
    public function __construct(
        private readonly NotificationType $type,
        private readonly array $params,
        private readonly array $rendered,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => $this->type->value,
            'title' => $this->rendered['title'],
            'body' => $this->rendered['body'],
            'url' => $this->rendered['url'],
            'params' => $this->params,
        ];
    }
}
