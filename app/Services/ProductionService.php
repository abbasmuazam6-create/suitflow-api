<?php

namespace App\Services;

use App\Models\BatchFabricIssue;
use App\Models\BatchStageEntry;
use App\Models\Fabric;
use App\Models\Product;
use App\Models\ProductionBatch;
use App\Models\ProductionStage;
use App\Models\User;
use App\Support\Features;
use App\Support\Quantity;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Making suits in house: a batch takes fabric, passes through the business's
 * stages, and its good pieces become barcoded stock.
 */
class ProductionService
{
    public function __construct(
        private readonly StockService $stock,
        private readonly BarcodeService $barcodes,
        private readonly TenantContext $tenant,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, ProductionBatch>
     */
    public function paginate(array $filters, int $perPage = 25): LengthAwarePaginator
    {
        return ProductionBatch::query()
            ->with('product')
            ->withSum('fabricIssues as fabric_cost', 'cost')
            ->withSum('stageEntries as labour_cost', 'cost')
            ->when($filters['status'] ?? null, fn (Builder $q, $v) => $q->where('status', $v))
            ->when($filters['product_id'] ?? null, fn (Builder $q, $v) => $q->where('product_id', $v))
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function find(int $id): ProductionBatch
    {
        return ProductionBatch::query()
            ->with(['product', 'fabricIssues.fabric', 'stageEntries.stage'])
            ->withSum('fabricIssues as fabric_cost', 'cost')
            ->withSum('stageEntries as labour_cost', 'cost')
            ->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $user): ProductionBatch
    {
        return DB::transaction(function () use ($data, $user): ProductionBatch {
            $batch = ProductionBatch::query()->create([
                'code' => 'B-'.str_pad((string) $this->barcodes->nextValue('batch'), 4, '0', STR_PAD_LEFT),
                'product_id' => $data['product_id'],
                'planned_quantity' => $data['planned_quantity'],
                'status' => ProductionBatch::OPEN,
                'started_on' => $data['started_on'],
                'notes' => $data['notes'] ?? null,
                'created_by' => $user->getKey(),
            ]);

            foreach ($data['fabrics'] ?? [] as $line) {
                $this->issue($batch, (int) $line['fabric_id'], $line['quantity'], $user);
            }

            return $this->find($batch->getKey());
        });
    }

    /**
     * Take fabric out of stock for a batch, costed at its average cost.
     */
    public function issueFabric(ProductionBatch $batch, int $fabricId, int|float|string $quantity, User $user): ProductionBatch
    {
        $this->assertOpen($batch);

        DB::transaction(fn () => $this->issue($batch, $fabricId, $quantity, $user));

        return $this->find($batch->getKey());
    }

    /**
     * Record work at one stage: pieces in, passed on, and rejected.
     *
     * @param  array<string, mixed>  $data
     */
    public function addStageEntry(ProductionBatch $batch, array $data, User $user): ProductionBatch
    {
        $this->assertOpen($batch);

        $stage = ProductionStage::query()->findOrFail((int) $data['production_stage_id']);
        if (! $stage->is_active) {
            throw ValidationException::withMessages(['production_stage_id' => ['This stage is not active.']]);
        }

        $in = (int) $data['quantity_in'];
        $out = (int) $data['quantity_out'];
        $rejected = (int) ($data['rejected'] ?? 0);

        if ($out + $rejected !== $in) {
            throw ValidationException::withMessages(['quantity_out' => ['Passed on plus rejected must equal the pieces received.']]);
        }

        if ($rejected > 0) {
            $this->tenant->requireFeature(Features::QUALITY_CHECK);
        }

        $available = $this->availableAt($batch, $stage);
        if ($in > $available) {
            throw ValidationException::withMessages(['quantity_in' => ["Only $available pieces are ready for this stage."]]);
        }

        BatchStageEntry::query()->create([
            'production_batch_id' => $batch->getKey(),
            'production_stage_id' => $stage->getKey(),
            'quantity_in' => $in,
            'quantity_out' => $out,
            'rejected' => $rejected,
            'worker_name' => $data['worker_name'] ?? null,
            'cost' => (int) ($data['cost'] ?? 0),
            'done_on' => $data['done_on'],
            'note' => $data['note'] ?? null,
            'created_by' => $user->getKey(),
        ]);

        return $this->find($batch->getKey());
    }

    /**
     * Finish a batch: its good pieces become suits in the warehouse, each
     * costed at an equal share of the batch's fabric and labour.
     *
     * @param  array<string, mixed>  $data
     */
    public function complete(ProductionBatch $batch, array $data, User $user): ProductionBatch
    {
        $this->assertOpen($batch);

        $ceiling = $this->finishedCeiling($batch);
        $good = isset($data['good_quantity']) ? (int) $data['good_quantity'] : $ceiling;

        if ($good < 1 || $good > $ceiling) {
            throw ValidationException::withMessages(['good_quantity' => ["Enter between 1 and $ceiling good pieces."]]);
        }

        $barcodes = array_values(array_filter($data['barcodes'] ?? [], fn ($code) => $code !== null && $code !== ''));
        if ($barcodes !== [] && count($barcodes) !== $good) {
            throw ValidationException::withMessages(['barcodes' => ['Give one barcode for every suit, or none.']]);
        }

        return DB::transaction(function () use ($batch, $data, $user, $good, $barcodes): ProductionBatch {
            $fresh = $this->find($batch->getKey());
            $totalCost = (int) $fresh->fabric_cost + (int) $fresh->labour_cost;
            $unitCost = intdiv($totalCost + intdiv($good, 2), $good);

            $product = Product::query()->findOrFail($batch->product_id);
            $price = isset($data['selling_price']) ? (int) $data['selling_price'] : $product->selling_price;

            for ($i = 0; $i < $good; $i++) {
                $this->stock->receive(
                    $product,
                    $unitCost,
                    $price,
                    [
                        'size' => $data['size'] ?? null,
                        'color' => $data['color'] ?? null,
                        'barcode' => $barcodes[$i] ?? null,
                        'received_on' => $data['completed_on'] ?? now()->toDateString(),
                    ],
                    'production',
                    $batch->getKey(),
                    $user->getKey(),
                );
            }

            $batch->update([
                'status' => ProductionBatch::COMPLETED,
                'good_quantity' => $good,
                'completed_on' => $data['completed_on'] ?? now()->toDateString(),
            ]);

            return $this->find($batch->getKey());
        });
    }

    /**
     * Cancel a batch that has had no work recorded; its fabric goes back to
     * stock.
     */
    public function cancel(ProductionBatch $batch, User $user): ProductionBatch
    {
        $this->assertOpen($batch);

        if ($batch->stageEntries()->exists()) {
            throw ValidationException::withMessages(['status' => ['Work has been recorded on this batch, so it cannot be cancelled. Complete it with the good pieces instead.']]);
        }

        return DB::transaction(function () use ($batch, $user): ProductionBatch {
            foreach ($batch->fabricIssues()->get() as $issue) {
                $fabric = Fabric::query()->lockForUpdate()->findOrFail($issue->fabric_id);
                $this->stock->addFabric($fabric, $issue->quantity, $issue->unit_cost, null, $user->getKey());
            }

            $batch->update(['status' => ProductionBatch::CANCELLED]);

            return $this->find($batch->getKey());
        });
    }

    private function issue(ProductionBatch $batch, int $fabricId, int|float|string $quantity, User $user): void
    {
        $qty = Quantity::fromInput($quantity);
        if ($qty <= 0) {
            throw ValidationException::withMessages(['quantity' => ['Enter a quantity above zero.']]);
        }

        $fabric = Fabric::query()->findOrFail($fabricId);
        $unitCost = $fabric->average_cost;

        $this->stock->removeFabric($fabric, $qty, 'fabric_out', 'production_batch', $batch->getKey(), null, $user->getKey());

        BatchFabricIssue::query()->create([
            'production_batch_id' => $batch->getKey(),
            'fabric_id' => $fabric->getKey(),
            'quantity' => $qty,
            'unit_cost' => $unitCost,
            'cost' => Quantity::times($qty, $unitCost),
        ]);
    }

    private function assertOpen(ProductionBatch $batch): void
    {
        if ($batch->status !== ProductionBatch::OPEN) {
            throw ValidationException::withMessages(['status' => ['This batch is already '.$batch->status.'.']]);
        }
    }

    /**
     * Pieces waiting to enter a stage: what the previous stage passed on (or
     * the batch plan for the first stage) minus what this stage already took.
     */
    private function availableAt(ProductionBatch $batch, ProductionStage $stage): int
    {
        $previous = ProductionStage::query()
            ->where('is_active', true)
            ->where(fn (Builder $q) => $q
                ->where('position', '<', $stage->position)
                ->orWhere(fn (Builder $same) => $same->where('position', $stage->position)->where('id', '<', $stage->id)))
            ->orderByDesc('position')
            ->orderByDesc('id')
            ->first();

        $entries = $batch->stageEntries()->get();

        $source = $previous === null
            ? $batch->planned_quantity
            : (int) $entries->where('production_stage_id', $previous->id)->sum('quantity_out');

        return $source - (int) $entries->where('production_stage_id', $stage->id)->sum('quantity_in');
    }

    /**
     * The most suits the batch can finish with: what the last stage with work
     * passed on, or the plan when no work was recorded.
     */
    private function finishedCeiling(ProductionBatch $batch): int
    {
        $entries = $batch->stageEntries()->with('stage')->get();

        if ($entries->isEmpty()) {
            return $batch->planned_quantity;
        }

        $last = $entries->sortBy(fn ($entry) => [$entry->stage->position, $entry->stage->id])->last()->stage;

        return (int) $entries->where('production_stage_id', $last->id)->sum('quantity_out');
    }
}
