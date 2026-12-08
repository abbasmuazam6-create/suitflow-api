<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Sale;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Sale
 */
class SaleResource extends JsonResource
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
            'customer' => $this->whenLoaded('customer', fn () => $this->customer === null ? null : ['id' => $this->customer->id, 'name' => $this->customer->name]),
            'representative_id' => $this->representative_id,
            'sold_on' => $this->sold_on?->toDateString(),
            'payment_type' => $this->payment_type,
            'subtotal' => $this->subtotal,
            'discount' => $this->discount,
            'total' => $this->total,
            'paid' => $this->paid,
            'due' => $this->total - $this->paid,
            'note' => $this->note,
            'items_count' => $this->whenCounted('items'),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($line) => [
                'id' => $line->id,
                'stock_item_id' => $line->stock_item_id,
                'barcode' => $line->stockItem?->barcode,
                'product' => $line->stockItem?->product?->name,
                'price' => $line->price,
                'returned' => $line->returned,
            ])->values()),
            'returns' => $this->when(isset($this->returns_list), fn () => SaleReturnResource::collection($this->returns_list)),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
