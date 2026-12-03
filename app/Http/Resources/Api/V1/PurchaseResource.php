<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Purchase;
use App\Support\Quantity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Purchase
 */
class PurchaseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'supplier' => $this->whenLoaded('supplier', fn () => ['id' => $this->supplier->id, 'name' => $this->supplier->name]),
            'kind' => $this->kind,
            'reference' => $this->reference,
            'purchased_on' => $this->purchased_on?->toDateString(),
            'total' => $this->total,
            'paid' => $this->paid,
            'due' => $this->total - $this->paid,
            'notes' => $this->notes,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'id' => $item->id,
                'fabric' => $item->fabric ? ['id' => $item->fabric->id, 'name' => $item->fabric->name, 'unit' => $item->fabric->unit] : null,
                'product' => $item->product ? ['id' => $item->product->id, 'name' => $item->product->name] : null,
                'quantity' => Quantity::format($item->quantity),
                'unit_cost' => $item->unit_cost,
                'line_total' => $item->line_total,
                'selling_price' => $item->selling_price,
                'size' => $item->size,
                'color' => $item->color,
            ])->all()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
