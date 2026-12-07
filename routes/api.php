<?php

use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetController;
use App\Http\Controllers\Api\V1\Profile\ProfileController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Support\ApiResponse;
use Illuminate\Support\Facades\Route;

// O Laravel acrescenta automaticamente o prefixo /api; aqui acrescentamos /v1.
Route::prefix('v1')->group(function () {
    Route::get('ping', fn () => ApiResponse::success('API do Findster operacional.', ['version' => 'v1']));

    // Autenticação
    Route::prefix('auth')->group(function () {
        Route::post('register', [AuthController::class, 'register'])->middleware('throttle:auth');
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
        Route::post('forgot-password', [PasswordResetController::class, 'forgot'])->middleware('throttle:auth');
        Route::post('reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:auth');

        // Uma conta suspensa ainda pode terminar a sessão.
        Route::post('logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
    });

    // Perfil do utilizador autenticado
    Route::middleware(['auth:sanctum', EnsureAccountIsActive::class])
        ->prefix('me')
        ->group(function () {
            Route::get('/', [ProfileController::class, 'show']);
            Route::patch('/', [ProfileController::class, 'update']);
            Route::put('password', [ProfileController::class, 'updatePassword']);
        });

    // Área administrativa (Administrador e Operador). Rota de teste das permissões.
    Route::middleware(['auth:sanctum', 'role:administrador,operador'])
        ->prefix('admin')
        ->group(function () {
            Route::get('ping', fn () => ApiResponse::success('Acesso administrativo confirmado.'));
        });
});
