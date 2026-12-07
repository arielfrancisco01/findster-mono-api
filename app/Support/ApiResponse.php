<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;

/**
 * Envelope único de resposta da API do Findster.
 * Sucesso: {"success": true,  "message": "...", "data": ...}
 * Erro:    {"success": false, "message": "...", "errors": {...}}
 */
class ApiResponse
{
    public static function success(string $message, mixed $data = null, int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data ?? (object) [],
        ], $status);
    }

    public static function error(string $message, int $status = 400, array $errors = []): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'errors' => (object) $errors,
        ], $status);
    }
}
