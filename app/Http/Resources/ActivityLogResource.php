<?php

namespace App\Http\Resources;

use App\Http\Controllers\Api\V1\Admin\ActivityLogController;
use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * Entrada do registo de actividades. O registo só guarda identificadores, estados e contagens;
 * o código público do assunto vem de {@see ActivityLogController}.
 *
 * @mixin ActivityLog
 */
class ActivityLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'action' => $this->action,
            'user' => $this->user ? ['id' => $this->user->id, 'name' => $this->user->name] : null,
            'subject' => $this->subject_type ? [
                'type' => Str::snake(class_basename($this->subject_type)),
                'id' => $this->subject_id,
                'code' => $this->resource->subject_code ?? null,
            ] : null,
            'properties' => $this->properties,
            'ip_address' => $this->ip_address,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
