<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['purchase_id', 'fabric_id', 'product_id', 'quantity', 'unit_cost', 'line_total', 'selling_price', 'size', 'color'])]
class PurchaseItem extends Model
{
    use BelongsToBusiness;

    public function fabric(): BelongsTo
    {
        return $this->belongsTo(Fabric::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_cost' => 'integer',
            'line_total' => 'integer',
            'selling_price' => 'integer',
        ];
    }
}
