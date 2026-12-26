<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Email da caixa de saída, para o administrador. Não mostra o texto nem o endereço do destinatário. @mixin \App\Models\EmailDelivery */
class EmailDeliveryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'subject' => $this->subject,
            'status' => $this->status,
            'attempts' => $this->attempts,
            'last_error' => $this->last_error,
            'user' => $this->user ? ['id' => $this->user->id, 'name' => $this->user->name] : null,
            'next_attempt_at' => $this->next_attempt_at?->toIso8601String(),
            'sent_at' => $this->sent_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
