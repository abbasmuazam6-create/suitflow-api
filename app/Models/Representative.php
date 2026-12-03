<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id', 'name', 'phone', 'address', 'notes', 'opening_balance', 'commission_rule_id', 'is_active'])]
class Representative extends Model
{
    use BelongsToBusiness;

    public function villageLinks(): HasMany
    {
        return $this->hasMany(RepresentativeVillage::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'opening_balance' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
