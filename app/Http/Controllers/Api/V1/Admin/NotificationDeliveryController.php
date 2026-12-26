<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\EmailDeliveryResource;
use App\Models\EmailDelivery;
use App\Services\Notifications\EmailDispatcher;
use App\Support\ActivityLogger;
use App\Support\ApiResponse;
use App\Support\Paginated;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/** Emails da caixa de saída (só o Administrador): ver o que falhou, reenviar e testar o SMTP. */
class NotificationDeliveryController extends Controller
{
    public function __construct(private readonly EmailDispatcher $dispatcher) {}

    /** Filtros: status (pendente, enviado, falhado, cancelado) e type. Traz também as contagens por estado. */
    public function index(Request $request): JsonResponse
    {
        $status = (string) $request->query('status');
        $type = trim((string) $request->query('type', ''));

        $query = EmailDelivery::query()
            ->with('user:id,name')
            ->when(in_array($status, [EmailDelivery::PENDING, EmailDelivery::SENT, EmailDelivery::FAILED, EmailDelivery::CANCELLED], true), fn ($q) => $q->where('status', $status))
            ->when($type !== '', fn ($q) => $q->where('type', $type))
            ->latest('id');

        $response = Paginated::response('Emails obtidos com sucesso.', $query->paginate(Paginated::perPage($request, 30)), EmailDeliveryResource::class);

        $counts = EmailDelivery::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $data = $response->getData(true);
        $data['data']['counts'] = [
            EmailDelivery::PENDING => (int) ($counts[EmailDelivery::PENDING] ?? 0),
            EmailDelivery::SENT => (int) ($counts[EmailDelivery::SENT] ?? 0),
            EmailDelivery::FAILED => (int) ($counts[EmailDelivery::FAILED] ?? 0),
            EmailDelivery::CANCELLED => (int) ($counts[EmailDelivery::CANCELLED] ?? 0),
        ];

        return response()->json($data);
    }

    /** Volta a pôr um email falhado na fila (só os falhados). */
    public function retry(EmailDelivery $delivery): JsonResponse
    {
        if ($delivery->status !== EmailDelivery::FAILED) {
            throw ApiException::conflict('Só se podem reenviar os emails que falharam.');
        }

        $this->dispatcher->retry($delivery);
        ActivityLogger::log('notification.email_retried', $delivery, ['type' => $delivery->type]);

        return ApiResponse::success('Email posto outra vez na fila.', ['delivery' => (new EmailDeliveryResource($delivery->load('user:id,name')))->resolve()]);
    }

    /** Envia já um email de teste para o endereço do próprio administrador, para verificar o SMTP. */
    public function test(Request $request): JsonResponse
    {
        try {
            $this->dispatcher->sendTest($request->user());
        } catch (Throwable $e) {
            report($e);

            throw new ApiException('Não foi possível enviar o email de teste. '.EmailDispatcher::sanitize($e), 502);
        }

        return ApiResponse::success('Email de teste enviado. Verifique a sua caixa de correio.');
    }
}
