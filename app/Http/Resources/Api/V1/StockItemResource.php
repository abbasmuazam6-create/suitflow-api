<?php

namespace App\Http\Resources\Api\V1;

use App\Models\StockItem;
use App\Support\Access\Permissions;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Cost price is shown only to people who work with purchasing, stock or
 * accounts, so a representative sees the selling price and not the margin.
 *
 * @mixin StockItem
 */
class StockItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $seesCost = $user !== null && (
            $user->can(Permissions::INVENTORY_MANAGE)
            || $user->can(Permissions::PURCHASES_VIEW)
            || $user->can(Permissions::ACCOUNTS_VIEW)
        );

        return [
            'id' => $this->id,
            'barcode' => $this->barcode,
            'product' => $this->whenLoaded('product', fn () => [
                'id' => $this->product->id,
                'name' => $this->product->name,
                'code' => $this->product->code,
            ]),
            'cost_price' => $this->when($seesCost, $this->cost_price),
            'selling_price' => $this->selling_price,
            'status' => $this->status,
            'representative_id' => $this->representative_id,
            'size' => $this->size,
            'color' => $this->color,
            'received_on' => $this->received_on?->toDateString(),
            'write_off_reason' => $this->write_off_reason,
            'notes' => $this->notes,
        ];
    }
}
