<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Support\EventDate;
use App\Http\Controllers\Controller;
use App\Http\Resources\ActivityLogResource;
use App\Models\ActivityLog;
use App\Models\CollectionPoint;
use App\Models\Document;
use App\Models\DocumentMatch;
use App\Models\DocumentType;
use App\Models\RecoveryRequest;
use App\Support\Paginated;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Registo de actividades (só o perfil Administrador). Contém identificadores e estados, nunca dados pessoais. */
class ActivityLogController extends Controller
{
    /** Como obter o código legível de cada tipo de assunto: classe => coluna. */
    private const CODES = [
        Document::class => 'public_code',
        RecoveryRequest::class => 'public_code',
        DocumentMatch::class => 'public_id',
        DocumentType::class => 'slug',
        CollectionPoint::class => 'name',
    ];

    /** Filtros: action (exacta ou prefixo, ex. «recovery.»), user_id, from, to. */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.EventDate::today()],
            'to' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.EventDate::today(), ...($request->filled('from') ? ['after_or_equal:from'] : [])],
        ]);

        $action = trim((string) $request->query('action', ''));

        $query = ActivityLog::query()
            ->with('user:id,name')
            ->when($action !== '', function ($q) use ($action) {
                str_ends_with($action, '.')
                    ? $q->where('action', 'like', str_replace(['%', '_'], ['\\%', '\\_'], $action).'%')
                    : $q->where('action', $action);
            })
            ->when($request->query('user_id'), fn ($q, $id) => $q->where('user_id', (int) $id))
            ->when($this->date($request->query('from')), fn ($q, $d) => $q->where('created_at', '>=', $d->startOfDay()))
            ->when($this->date($request->query('to')), fn ($q, $d) => $q->where('created_at', '<=', $d->endOfDay()))
            ->latest('id');

        $page = $query->paginate(Paginated::perPage($request, 30));

        $this->attachCodes($page->getCollection());

        return Paginated::response('Registo de actividades obtido com sucesso.', $page, ActivityLogResource::class);
    }

    /** Junta o código legível do assunto com uma consulta por tipo (em vez de uma por linha). */
    private function attachCodes($logs): void
    {
        foreach (self::CODES as $class => $column) {
            $ids = $logs->where('subject_type', $class)->pluck('subject_id')->filter()->unique();

            if ($ids->isEmpty()) {
                continue;
            }

            $codes = $class::query()->whereIn('id', $ids)->pluck($column, 'id');

            foreach ($logs->where('subject_type', $class) as $log) {
                $log->subject_code = $codes[$log->subject_id] ?? null;
            }
        }
    }

    private function date(mixed $value): ?Carbon
    {
        try {
            return $value ? Carbon::createFromFormat('Y-m-d', (string) $value) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
