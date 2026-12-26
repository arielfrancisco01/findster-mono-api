<?php

namespace App\Console\Commands;

use App\Services\Notifications\EmailDispatcher;
use Illuminate\Console\Command;

class NotificationsSendCommand extends Command
{
    protected $signature = 'notifications:send';

    protected $description = 'Envia os emails da caixa de saída (agendado todos os minutos; as falhas voltam a ser tentadas mais tarde)';

    public function handle(EmailDispatcher $dispatcher): int
    {
        $r = $dispatcher->sendDue();

        $this->info("Emails: {$r['sent']} enviados, {$r['retry']} a repetir, {$r['failed']} falhados, {$r['cancelled']} cancelados.");

        return self::SUCCESS;
    }
}
