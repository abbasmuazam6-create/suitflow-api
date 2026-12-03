<?php

namespace App\Http\Resources\Api\V1;

use App\Models\StockMovement;
use App\Support\Quantity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StockMovement
 */
class StockMovementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'stock_item_id' => $this->stock_item_id,
            'barcode' => $this->whenLoaded('stockItem', fn () => $this->stockItem?->barcode),
            'fabric_id' => $this->fabric_id,
            'quantity' => Quantity::format($this->quantity),
            'representative_id' => $this->representative_id,
            'reference_type' => $this->reference_type,
            'reference_id' => $this->reference_id,
            'note' => $this->note,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
