<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'product_id', 'planned_quantity', 'status', 'started_on', 'completed_on', 'good_quantity', 'notes', 'created_by'])]
class ProductionBatch extends Model
{
    use BelongsToBusiness;

    public const OPEN = 'open';

    public const COMPLETED = 'completed';

    public const CANCELLED = 'cancelled';

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function fabricIssues(): HasMany
    {
        return $this->hasMany(BatchFabricIssue::class);
    }

    public function stageEntries(): HasMany
    {
        return $this->hasMany(BatchStageEntry::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'planned_quantity' => 'integer',
            'good_quantity' => 'integer',
            'started_on' => 'date',
            'completed_on' => 'date',
        ];
    }
}
