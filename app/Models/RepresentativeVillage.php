<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['representative_id', 'village_id'])]
class RepresentativeVillage extends Model
{
    use BelongsToBusiness;

    public function village(): BelongsTo
    {
        return $this->belongsTo(Village::class);
    }
}
