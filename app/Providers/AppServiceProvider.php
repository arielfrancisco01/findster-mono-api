<?php

namespace App\Providers;

use App\Support\Settings;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Settings::class);
    }

    public function boot(): void
    {
        // Aplica ao config() as definições alteradas no painel (config/settings.php). Tem de vir primeiro.
        $this->app->make(Settings::class)->apply();

        // Os limites vêm da configuração (editáveis no painel, dentro de limites seguros) e lêem-se em cada pedido.
        $perUser = fn (Request $request, string $prefix) => $prefix.'|'.($request->user()?->id ?? $request->ip());

        // Limite geral para registo e recuperação de palavra-passe.
        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute((int) config('findster.limits.auth_per_minute'))->by($request->ip()));

        // Limite mais apertado para login, por combinação email + IP (trava tentativas de adivinhação).
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute((int) config('findster.limits.login_per_minute'))->by(
            Str::lower((string) $request->input('email')).'|'.$request->ip()
        ));

        RateLimiter::for('public-read', fn (Request $request) => Limit::perMinute((int) config('findster.limits.public_reads_per_minute'))->by($perUser($request, 'read')));
        RateLimiter::for('image-upload', fn (Request $request) => Limit::perMinute((int) config('findster.limits.image_uploads_per_minute'))->by($perUser($request, 'upload')));
        RateLimiter::for('ocr-run', fn (Request $request) => Limit::perMinute((int) config('findster.limits.ocr_runs_per_minute'))->by($perUser($request, 'ocr')));

        // Pesquisa por número: por conta (não por IP, que se contorna), para travar quem testa números em massa.
        RateLimiter::for('number-search', fn (Request $request) => Limit::perHour((int) config('findster.limits.number_search_per_hour'))->by($perUser($request, 'search')));

        RateLimiter::for('lost-alerts', fn (Request $request) => Limit::perHour((int) config('findster.limits.lost_alerts_per_hour'))->by($perUser($request, 'alert')));

        // O link de recuperação aponta para o frontend, não para a API.
        ResetPassword::createUrlUsing(function (object $user, string $token) {
            return rtrim(config('findster.frontend_url'), '/')
                .'/redefinir-passe?token='.$token
                .'&email='.urlencode($user->getEmailForPasswordReset());
        });
    }
}
