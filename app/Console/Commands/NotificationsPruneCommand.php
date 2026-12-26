<?php

namespace App\Console\Commands;

use App\Models\EmailDelivery;
use Illuminate\Console\Command;
use Illuminate\Notifications\DatabaseNotification;

class NotificationsPruneCommand extends Command
{
    protected $signature = 'notifications:prune';

    protected $description = 'Apaga notificações e emails antigos (não se guarda mais do que o necessário)';

    public function handle(): int
    {
        $read = DatabaseNotification::query()->whereNotNull('read_at')
            ->where('read_at', '<', now()->subDays((int) config('notifications.keep_read_days')))->delete();

        $unread = DatabaseNotification::query()
            ->where('created_at', '<', now()->subDays((int) config('notifications.keep_unread_days')))->delete();

        $sent = EmailDelivery::query()->whereIn('status', [EmailDelivery::SENT, EmailDelivery::CANCELLED])
            ->where('updated_at', '<', now()->subDays((int) config('notifications.keep_sent_email_days')))->delete();

        $failed = EmailDelivery::query()->where('status', EmailDelivery::FAILED)
            ->where('updated_at', '<', now()->subDays((int) config('notifications.keep_failed_email_days')))->delete();

        $this->info('Apagadas: '.($read + $unread).' notificações e '.($sent + $failed).' emails.');

        return self::SUCCESS;
    }
}
