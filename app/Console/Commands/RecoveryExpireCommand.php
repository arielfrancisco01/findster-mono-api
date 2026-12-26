<?php

namespace App\Console\Commands;

use App\Services\Recovery\RecoveryService;
use Illuminate\Console\Command;

class RecoveryExpireCommand extends Command
{
    protected $signature = 'recovery:expire';

    protected $description = 'Expira os pedidos aprovados cujo prazo de levantamento terminou e liberta os documentos';

    public function handle(RecoveryService $recovery): int
    {
        $this->info('Pedidos expirados: '.$recovery->expireOverdue().'.');

        return self::SUCCESS;
    }
}
