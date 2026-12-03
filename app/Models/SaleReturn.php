<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['client_uuid', 'sale_id', 'customer_id', 'representative_id', 'returned_on', 'credit_amount', 'refund_amount', 'note', 'created_by'])]
class SaleReturn extends Model
{
    use BelongsToBusiness;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'returned_on' => 'date',
            'credit_amount' => 'integer',
            'refund_amount' => 'integer',
        ];
    }
}
