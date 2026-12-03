<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['product_id', 'barcode', 'cost_price', 'selling_price', 'status', 'representative_id', 'size', 'color', 'source', 'source_id', 'received_on', 'write_off_reason', 'notes'])]
class StockItem extends Model
{
    use BelongsToBusiness;

    public const IN_WAREHOUSE = 'in_warehouse';

    public const WITH_REPRESENTATIVE = 'with_representative';

    public const SOLD = 'sold';

    public const WRITTEN_OFF = 'written_off';

    public const RETURNED_TO_SUPPLIER = 'returned_to_supplier';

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
            'cost_price' => 'integer',
            'selling_price' => 'integer',
            'received_on' => 'date',
        ];
    }
}
