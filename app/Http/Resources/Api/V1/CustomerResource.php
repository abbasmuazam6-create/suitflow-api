<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Customer
 */
class CustomerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'address' => $this->address,
            'village_id' => $this->village_id,
            'representative_id' => $this->representative_id,
            'credit_limit' => $this->credit_limit,
            'opening_balance' => $this->opening_balance,
            'balance' => $this->when($this->resource->getAttribute('balance') !== null, fn () => $this->resource->getAttribute('balance')),
            'notes' => $this->notes,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
