<?php

namespace App\Http\Resources;

use App\Models\CollectionPoint;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CollectionPoint */
class CollectionPointResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'address' => $this->address,
            'municipality' => $this->municipality?->name,
            'opening_hours' => $this->opening_hours,
            'phone' => $this->phone,
            'is_active' => $this->is_active,
        ];
    }
}
