<?php

namespace App\Providers;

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
        //
    }

    public function boot(): void
    {
        // Limite geral para registo e recuperação de palavra-passe.
        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        // Limite mais apertado para login, por combinação email + IP (trava tentativas de adivinhação).
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by(
            Str::lower((string) $request->input('email')).'|'.$request->ip()
        ));

        // O link de recuperação aponta para o frontend, não para a API.
        ResetPassword::createUrlUsing(function (object $user, string $token) {
            return rtrim(config('findster.frontend_url'), '/')
                .'/redefinir-passe?token='.$token
                .'&email='.urlencode($user->getEmailForPasswordReset());
        });
    }
}
