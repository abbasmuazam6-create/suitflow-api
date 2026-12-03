<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Recovery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Recovery
 */
class RecoveryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'client_uuid' => $this->client_uuid,
            'customer_id' => $this->customer_id,
            'representative_id' => $this->representative_id,
            'amount' => $this->amount,
            'received_on' => $this->received_on?->toDateString(),
            'note' => $this->note,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
