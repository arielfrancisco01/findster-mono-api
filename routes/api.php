<?php

use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetController;
use App\Http\Controllers\Api\V1\Documents\DocumentController;
use App\Http\Controllers\Api\V1\Documents\OcrController;
use App\Http\Controllers\Api\V1\Documents\PublicDocumentController;
use App\Http\Controllers\Api\V1\Meta\MetaController;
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

    // Dados de referência (públicos)
    Route::prefix('meta')->middleware('throttle:60,1')->group(function () {
        Route::get('document-types', [MetaController::class, 'documentTypes']);
        Route::get('municipalities', [MetaController::class, 'municipalities']);
    });

    // Consulta pública (visitantes)
    Route::prefix('public')->middleware('throttle:60,1')->group(function () {
        Route::get('found', [PublicDocumentController::class, 'foundIndex']);
        Route::get('found/{code}', [PublicDocumentController::class, 'foundShow']);
        Route::get('found/{code}/image', [PublicDocumentController::class, 'foundImage']);
        Route::get('lost', [PublicDocumentController::class, 'lostIndex']);
    });

    // Área autenticada (conta activa)
    Route::middleware(['auth:sanctum', EnsureAccountIsActive::class])->group(function () {
        // Perfil
        Route::prefix('me')->group(function () {
            Route::get('/', [ProfileController::class, 'show']);
            Route::patch('/', [ProfileController::class, 'update']);
            Route::put('password', [ProfileController::class, 'updatePassword']);
            Route::get('documents', [DocumentController::class, 'mine']);
        });

        // Documentos perdidos e achados
        Route::post('documents', [DocumentController::class, 'store']);
        Route::get('documents/{document}', [DocumentController::class, 'show']);
        Route::patch('documents/{document}', [DocumentController::class, 'update']);
        Route::delete('documents/{document}', [DocumentController::class, 'destroy']);
        Route::post('documents/{document}/submit', [DocumentController::class, 'submit']);
        Route::post('documents/{document}/image', [DocumentController::class, 'uploadImage'])->middleware('throttle:20,1');
        Route::get('documents/{document}/image', [DocumentController::class, 'image']);

        // Reconhecimento automático (OCR) e revisão
        Route::post('documents/{document}/ocr', [OcrController::class, 'run'])->middleware('throttle:10,1');
        Route::get('documents/{document}/ocr', [OcrController::class, 'show']);
        Route::post('documents/{document}/ocr/accept', [OcrController::class, 'accept']);
    });

    // Área administrativa (Administrador e Operador). Rota de teste das permissões.
    Route::middleware(['auth:sanctum', 'role:administrador,operador'])
        ->prefix('admin')
        ->group(function () {
            Route::get('ping', fn () => ApiResponse::success('Acesso administrativo confirmado.'));
        });
});
