<?php

use App\Http\Controllers\Api\V1\Admin\ActivityLogController;
use App\Http\Controllers\Api\V1\Admin\DocumentReviewController;
use App\Http\Controllers\Api\V1\Admin\DocumentTypeAdminController;
use App\Http\Controllers\Api\V1\Admin\MatchAdminController;
use App\Http\Controllers\Api\V1\Admin\NotificationDeliveryController;
use App\Http\Controllers\Api\V1\Admin\SettingsController;
use App\Http\Controllers\Api\V1\Admin\SummaryController;
use App\Http\Controllers\Api\V1\Admin\UserAdminController;
use App\Http\Controllers\Api\V1\Admin\VerificationQuestionController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetController;
use App\Http\Controllers\Api\V1\Documents\DocumentController;
use App\Http\Controllers\Api\V1\Documents\MatchController;
use App\Http\Controllers\Api\V1\Documents\OcrController;
use App\Http\Controllers\Api\V1\Documents\PublicDocumentController;
use App\Http\Controllers\Api\V1\Meta\MetaController;
use App\Http\Controllers\Api\V1\Notifications\NotificationController;
use App\Http\Controllers\Api\V1\Profile\ProfileController;
use App\Http\Controllers\Api\V1\Recovery\CollectionPointController;
use App\Http\Controllers\Api\V1\Recovery\DeliveryController;
use App\Http\Controllers\Api\V1\Recovery\LostAlertController;
use App\Http\Controllers\Api\V1\Recovery\NumberSearchController;
use App\Http\Controllers\Api\V1\Recovery\RecoveryRequestController;
use App\Http\Controllers\Api\V1\Recovery\RecoveryReviewController;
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
    Route::prefix('meta')->middleware('throttle:public-read')->group(function () {
        Route::get('document-types', [MetaController::class, 'documentTypes']);
        Route::get('municipalities', [MetaController::class, 'municipalities']);
        Route::get('collection-points', [MetaController::class, 'collectionPoints']);
    });

    // Consulta pública (visitantes)
    Route::prefix('public')->middleware('throttle:public-read')->group(function () {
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
            Route::get('matches', [MatchController::class, 'mine']);
            Route::get('recovery-requests', [RecoveryRequestController::class, 'mine']);

            // Notificações internas (cidadãos e equipa)
            Route::get('notifications', [NotificationController::class, 'index']);
            Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount']);
            Route::post('notifications/read-all', [NotificationController::class, 'markAllRead']);
            Route::post('notifications/{id}/read', [NotificationController::class, 'markRead']);
        });

        // Documentos perdidos e achados
        Route::post('documents', [DocumentController::class, 'store']);
        Route::get('documents/{document}', [DocumentController::class, 'show']);
        Route::patch('documents/{document}', [DocumentController::class, 'update']);
        Route::delete('documents/{document}', [DocumentController::class, 'destroy']);
        Route::post('documents/{document}/submit', [DocumentController::class, 'submit']);
        Route::post('documents/{document}/image', [DocumentController::class, 'uploadImage'])->middleware('throttle:image-upload');
        Route::get('documents/{document}/image', [DocumentController::class, 'image']);

        // Correspondências entre perdidos e achados (só o dono do perdido)
        Route::get('documents/{document}/matches', [MatchController::class, 'forDocument']);
        Route::post('matches/{documentMatch}/dismiss', [MatchController::class, 'dismiss']);

        // Procurar o meu documento (por tipo e número exacto) e «avisar-me se aparecer»
        Route::post('found/search', NumberSearchController::class)->middleware('throttle:number-search');
        Route::post('lost-alerts', [LostAlertController::class, 'store'])->middleware('throttle:lost-alerts');

        // Recuperação: o requerente responde às perguntas de verificação do tipo de documento
        Route::get('found/{code}/verification-questions', [RecoveryRequestController::class, 'questions']);
        Route::post('recovery-requests', [RecoveryRequestController::class, 'store']);
        Route::get('recovery-requests/{recoveryRequest}', [RecoveryRequestController::class, 'show']);
        Route::post('recovery-requests/{recoveryRequest}/respond', [RecoveryRequestController::class, 'respond']);
        Route::post('recovery-requests/{recoveryRequest}/cancel', [RecoveryRequestController::class, 'cancel']);

        // Reconhecimento automático (OCR) e revisão
        Route::post('documents/{document}/ocr', [OcrController::class, 'run'])->middleware('throttle:ocr-run');
        Route::get('documents/{document}/ocr', [OcrController::class, 'show']);
        Route::post('documents/{document}/ocr/accept', [OcrController::class, 'accept']);
    });

    // Área administrativa (Administrador e Operador). Rota de teste das permissões.
    Route::middleware(['auth:sanctum', EnsureAccountIsActive::class, 'role:administrador,operador'])
        ->prefix('admin')
        ->group(function () {
            Route::get('ping', fn () => ApiResponse::success('Acesso administrativo confirmado.'));

            // Painel inicial: números do que a pessoa pode tratar
            Route::get('summary', SummaryController::class);

            // Documentos: fila de verificação, correcção dos dados, aprovação e rejeição; correspondências
            Route::middleware('permission:analisar_documentos')->group(function () {
                Route::get('documents', [DocumentReviewController::class, 'index']);
                Route::get('documents/{document}', [DocumentReviewController::class, 'show']);
                Route::patch('documents/{document}/data', [DocumentReviewController::class, 'updateData']);
                Route::post('documents/{document}/approve', [DocumentReviewController::class, 'approve']);
                Route::post('documents/{document}/reject', [DocumentReviewController::class, 'reject']);
                Route::get('matches', [MatchAdminController::class, 'index']);
            });

            // Utilizadores e registo de actividades: só o perfil Administrador
            Route::middleware('role:administrador')->group(function () {
                Route::get('users', [UserAdminController::class, 'index']);
                Route::get('users/{user}', [UserAdminController::class, 'show']);
                Route::patch('users/{user}', [UserAdminController::class, 'update']);
                Route::get('permissions', [UserAdminController::class, 'permissions']);

                // Emails: caixa de saída, reenvio e teste do SMTP
                Route::get('notification-deliveries', [NotificationDeliveryController::class, 'index']);
                Route::post('notification-deliveries/{delivery}/retry', [NotificationDeliveryController::class, 'retry']);
                Route::post('notifications/test-email', [NotificationDeliveryController::class, 'test']);
                Route::get('activity-logs', [ActivityLogController::class, 'index']);

                // Configuração: definições, tipos de documento e perguntas de verificação
                Route::get('settings', [SettingsController::class, 'index']);
                Route::patch('settings', [SettingsController::class, 'update']);
                Route::post('settings/reset', [SettingsController::class, 'reset']);
                Route::get('document-types', [DocumentTypeAdminController::class, 'index']);
                Route::patch('document-types/{documentType}', [DocumentTypeAdminController::class, 'update']);
                Route::get('document-types/{documentType}/questions', [VerificationQuestionController::class, 'index']);
                Route::post('document-types/{documentType}/questions', [VerificationQuestionController::class, 'store']);
                Route::patch('verification-questions/{question}', [VerificationQuestionController::class, 'update']);
                Route::delete('verification-questions/{question}', [VerificationQuestionController::class, 'destroy']);
            });

            // Análise de pedidos de recuperação
            Route::middleware('permission:validar_pedidos')->group(function () {
                Route::get('recovery-requests', [RecoveryReviewController::class, 'index']);
                Route::get('recovery-requests/{recoveryRequest}', [RecoveryReviewController::class, 'show']);
                Route::post('recovery-requests/{recoveryRequest}/start', [RecoveryReviewController::class, 'start']);
                Route::post('recovery-requests/{recoveryRequest}/request-info', [RecoveryReviewController::class, 'requestInfo']);
                Route::post('recovery-requests/{recoveryRequest}/approve', [RecoveryReviewController::class, 'approve']);
                Route::post('recovery-requests/{recoveryRequest}/reject', [RecoveryReviewController::class, 'reject']);
            });

            // Entregas no balcão
            Route::middleware('permission:confirmar_entregas')->group(function () {
                Route::get('deliveries', [DeliveryController::class, 'index']);
                Route::get('deliveries/{recoveryRequest}', [DeliveryController::class, 'show']);
                Route::post('recovery-requests/{recoveryRequest}/complete', [DeliveryController::class, 'complete']);
            });

            // Pontos de recolha
            Route::middleware('permission:gerir_pontos_recolha')->group(function () {
                Route::get('collection-points', [CollectionPointController::class, 'index']);
                Route::post('collection-points', [CollectionPointController::class, 'store']);
                Route::patch('collection-points/{collectionPoint}', [CollectionPointController::class, 'update']);
                Route::delete('collection-points/{collectionPoint}', [CollectionPointController::class, 'destroy']);
            });
        });
});
