<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['production_batch_id', 'production_stage_id', 'quantity_in', 'quantity_out', 'rejected', 'worker_name', 'cost', 'done_on', 'note', 'created_by'])]
class BatchStageEntry extends Model
{
    use BelongsToBusiness;

    public function stage(): BelongsTo
    {
        return $this->belongsTo(ProductionStage::class, 'production_stage_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity_in' => 'integer',
            'quantity_out' => 'integer',
            'rejected' => 'integer',
            'cost' => 'integer',
            'done_on' => 'date',
        ];
    }
}
