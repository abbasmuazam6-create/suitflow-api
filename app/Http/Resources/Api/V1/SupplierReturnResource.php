<?php

namespace App\Http\Resources\Api\V1;

use App\Models\SupplierReturn;
use App\Support\Quantity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SupplierReturn
 */
class SupplierReturnResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'supplier_id' => $this->supplier_id,
            'returned_on' => $this->returned_on?->toDateString(),
            'amount' => $this->amount,
            'note' => $this->note,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'stock_item_id' => $item->stock_item_id,
                'fabric_id' => $item->fabric_id,
                'quantity' => Quantity::format($item->quantity),
                'amount' => $item->amount,
            ])->all()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
