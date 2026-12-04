<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Representative;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Representative
 */
class RepresentativeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'name' => $this->name,
            'phone' => $this->phone,
            'address' => $this->address,
            'notes' => $this->notes,
            'opening_balance' => $this->opening_balance,
            'commission_rule_id' => $this->commission_rule_id,
            'is_active' => $this->is_active,
            'villages' => $this->whenLoaded('villageLinks', fn () => $this->villageLinks
                ->map(fn ($link) => ['id' => $link->village_id, 'name' => $link->village?->name])
                ->values()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
