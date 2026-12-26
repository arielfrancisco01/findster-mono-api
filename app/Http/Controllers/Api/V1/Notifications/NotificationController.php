<?php

namespace App\Http\Controllers\Api\V1\Notifications;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use App\Support\ApiResponse;
use App\Support\Paginated;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Notificações internas de quem tem sessão iniciada (cidadãos e equipa). Cada pessoa só vê as suas. */
class NotificationController extends Controller
{
    /** `?unread=1` mostra só as não lidas. */
    public function index(Request $request): JsonResponse
    {
        $query = $request->user()->notifications()->latest()->orderByDesc('id');

        if ($request->boolean('unread')) {
            $query->whereNull('read_at');
        }

        return Paginated::response(
            'Notificações obtidas com sucesso.',
            $query->paginate(Paginated::perPage($request, 20)),
            NotificationResource::class
        );
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return ApiResponse::success('Contagem obtida com sucesso.', ['unread' => $request->user()->unreadNotifications()->count()]);
    }

    public function markRead(Request $request, string $id): JsonResponse
    {
        $notification = $request->user()->notifications()->whereKey($id)->firstOrFail();
        $notification->markAsRead();

        return ApiResponse::success('Notificação marcada como lida.', ['unread' => $request->user()->unreadNotifications()->count()]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return ApiResponse::success('Todas as notificações foram marcadas como lidas.', ['unread' => 0]);
    }
}
