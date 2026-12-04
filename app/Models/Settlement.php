<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['representative_id', 'settled_on', 'cash_received', 'commission_paid', 'note', 'created_by'])]
class Settlement extends Model
{
    use BelongsToBusiness;

    public function representative(): BelongsTo
    {
        return $this->belongsTo(Representative::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'settled_on' => 'date',
            'cash_received' => 'integer',
            'commission_paid' => 'integer',
        ];
    }
}
