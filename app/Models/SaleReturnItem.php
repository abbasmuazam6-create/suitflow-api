<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['sale_return_id', 'sale_item_id'])]
class SaleReturnItem extends Model
{
    use BelongsToBusiness;
}
