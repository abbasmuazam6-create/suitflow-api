<?php

namespace App\Http\Resources\Api\V1;

use App\Models\ProductionBatch;
use App\Support\Quantity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ProductionBatch
 */
class ProductionBatchResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $fabricCost = (int) ($this->fabric_cost ?? 0);
        $labourCost = (int) ($this->labour_cost ?? 0);

        return [
            'id' => $this->id,
            'code' => $this->code,
            'product' => $this->whenLoaded('product', fn () => ['id' => $this->product->id, 'name' => $this->product->name]),
            'planned_quantity' => $this->planned_quantity,
            'status' => $this->status,
            'started_on' => $this->started_on?->toDateString(),
            'completed_on' => $this->completed_on?->toDateString(),
            'good_quantity' => $this->good_quantity,
            'notes' => $this->notes,
            'fabric_cost' => $fabricCost,
            'labour_cost' => $labourCost,
            'total_cost' => $fabricCost + $labourCost,
            'fabric_issues' => $this->whenLoaded('fabricIssues', fn () => $this->fabricIssues->map(fn ($issue) => [
                'id' => $issue->id,
                'fabric' => ['id' => $issue->fabric->id, 'name' => $issue->fabric->name, 'unit' => $issue->fabric->unit],
                'quantity' => Quantity::format($issue->quantity),
                'unit_cost' => $issue->unit_cost,
                'cost' => $issue->cost,
            ])->all()),
            'stage_entries' => $this->whenLoaded('stageEntries', fn () => $this->stageEntries->map(fn ($entry) => [
                'id' => $entry->id,
                'stage' => ['id' => $entry->stage->id, 'name' => $entry->stage->name, 'is_quality_check' => $entry->stage->is_quality_check],
                'quantity_in' => $entry->quantity_in,
                'quantity_out' => $entry->quantity_out,
                'rejected' => $entry->rejected,
                'worker_name' => $entry->worker_name,
                'cost' => $entry->cost,
                'done_on' => $entry->done_on?->toDateString(),
                'note' => $entry->note,
            ])->all()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
