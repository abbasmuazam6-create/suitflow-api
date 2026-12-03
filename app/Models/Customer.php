<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'phone', 'address', 'village_id', 'representative_id', 'credit_limit', 'opening_balance', 'notes', 'is_active'])]
class Customer extends Model
{
    use BelongsToBusiness;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'credit_limit' => 'integer',
            'opening_balance' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
