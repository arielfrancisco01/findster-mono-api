<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Volta a procurar correspondências todas as noites (apanha registos publicados entretanto).
Schedule::command('matching:rescan')->dailyAt('03:00');

// Pedidos aprovados que ninguém levantou dentro do prazo expiram e o documento volta a ficar disponível.
Schedule::command('recovery:expire')->dailyAt('03:30');

// Notificações: o email sai por aqui (sem workers permanentes) e falhas voltam a ser tentadas mais tarde.
Schedule::command('notifications:send')->everyMinute()->withoutOverlapping();
Schedule::command('notifications:remind-collection')->dailyAt('08:00');
Schedule::command('notifications:prune')->weeklyOn(0, '04:00');
