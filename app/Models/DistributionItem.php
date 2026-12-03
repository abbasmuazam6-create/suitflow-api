<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['distribution_id', 'stock_item_id'])]
class DistributionItem extends Model
{
    use BelongsToBusiness;

    public function stockItem(): BelongsTo
    {
        return $this->belongsTo(StockItem::class);
    }
}
