<?php

namespace App\Http\Resources\Api\V1;

use App\Models\SaleReturn;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SaleReturn
 */
class SaleReturnResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'client_uuid' => $this->client_uuid,
            'sale_id' => $this->sale_id,
            'customer_id' => $this->customer_id,
            'returned_on' => $this->returned_on?->toDateString(),
            'credit_amount' => $this->credit_amount,
            'refund_amount' => $this->refund_amount,
            'note' => $this->note,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
