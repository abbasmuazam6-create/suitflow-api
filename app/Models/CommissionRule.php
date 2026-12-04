<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'type', 'value', 'basis', 'notes', 'is_active'])]
class CommissionRule extends Model
{
    use BelongsToBusiness;

    public const PERCENT = 'percent';

    public const FIXED_PER_SUIT = 'fixed_per_suit';

    public const ON_SALE = 'on_sale';

    public const ON_COLLECTION = 'on_collection';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
