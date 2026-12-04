<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Settlement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Settlement
 */
class SettlementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'representative_id' => $this->representative_id,
            'representative' => $this->whenLoaded('representative', fn () => ['id' => $this->representative->id, 'name' => $this->representative->name]),
            'settled_on' => $this->settled_on?->toDateString(),
            'cash_received' => $this->cash_received,
            'commission_paid' => $this->commission_paid,
            'note' => $this->note,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
