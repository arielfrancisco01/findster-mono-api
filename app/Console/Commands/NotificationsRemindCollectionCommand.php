<?php

namespace App\Console\Commands;

use App\Enums\NotificationType;
use App\Enums\RecoveryStatus;
use App\Models\RecoveryRequest;
use App\Services\Notifications\Notifier;
use Illuminate\Console\Command;

class NotificationsRemindCollectionCommand extends Command
{
    protected $signature = 'notifications:remind-collection';

    protected $description = 'Lembra os requerentes de que o prazo de levantamento está a acabar (uma só vez por pedido)';

    public function handle(Notifier $notifier): int
    {
        $days = (int) config('notifications.collect_reminder_days');

        if ($days <= 0) {
            $this->info('Lembretes desligados.');

            return self::SUCCESS;
        }

        // Apanha também os que ficaram para trás se o cron falhou um dia (o prazo ainda não passou).
        $due = RecoveryRequest::query()
            ->where('status', RecoveryStatus::Aprovado)
            ->whereNull('reminder_sent_at')
            ->whereDate('collect_until', '>=', now()->toDateString())
            ->whereDate('collect_until', '<=', now()->addDays($days)->toDateString())
            ->with('claimant')
            ->get();

        foreach ($due as $request) {
            $notifier->notify($request->claimant, NotificationType::CollectReminder, [
                'code' => $request->public_code,
                'date' => $request->collect_until->format('d/m/Y'),
            ]);

            $request->update(['reminder_sent_at' => now()]);
        }

        $this->info("Lembretes enviados: {$due->count()}.");

        return self::SUCCESS;
    }
}
