<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class Paginated
{
    public static function perPage(Request $request, int $default = 12): int
    {
        return min(max((int) $request->query('per_page', $default), 1), 50);
    }

    public static function response(string $message, LengthAwarePaginator $paginator, string $resourceClass): JsonResponse
    {
        return ApiResponse::success($message, [
            'items' => $resourceClass::collection($paginator->getCollection())->resolve(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }
}
