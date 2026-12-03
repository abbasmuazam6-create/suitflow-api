<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Distribution;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Distribution
 */
class DistributionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'representative_id' => $this->representative_id,
            'representative' => $this->whenLoaded('representative', fn () => ['id' => $this->representative->id, 'name' => $this->representative->name]),
            'distributed_on' => $this->distributed_on?->toDateString(),
            'note' => $this->note,
            'items_count' => $this->whenCounted('items'),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($line) => [
                'id' => $line->stock_item_id,
                'barcode' => $line->stockItem?->barcode,
                'product' => $line->stockItem?->product?->name,
                'selling_price' => $line->stockItem?->selling_price,
            ])->values()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
