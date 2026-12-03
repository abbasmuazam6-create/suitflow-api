<?php

namespace App\Services;

use App\Models\Distribution;
use App\Models\DistributionItem;
use App\Models\Representative;
use App\Models\StockItem;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Handing suits from the warehouse to a representative and taking them back.
 */
class DistributionService
{
    public function __construct(private readonly StockService $stock) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Distribution>
     */
    public function paginate(array $filters, int $perPage = 25): LengthAwarePaginator
    {
        return Distribution::query()
            ->with('representative')
            ->withCount('items')
            ->when($filters['representative_id'] ?? null, fn (Builder $q, $v) => $q->where('representative_id', $v))
            ->when($filters['type'] ?? null, fn (Builder $q, $v) => $q->where('type', $v))
            ->when($filters['from'] ?? null, fn (Builder $q, $v) => $q->whereDate('distributed_on', '>=', $v))
            ->when($filters['to'] ?? null, fn (Builder $q, $v) => $q->whereDate('distributed_on', '<=', $v))
            ->orderByDesc('distributed_on')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function find(int $id): Distribution
    {
        return Distribution::query()
            ->with(['representative', 'items.stockItem.product'])
            ->withCount('items')
            ->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $user): Distribution
    {
        $rep = Representative::query()->findOrFail((int) $data['representative_id']);
        $issue = $data['type'] === Distribution::ISSUE;

        if ($issue && ! $rep->is_active) {
            throw ValidationException::withMessages(['representative_id' => ['This representative is not active.']]);
        }

        return DB::transaction(function () use ($data, $user, $rep, $issue): Distribution {
            $items = $this->resolve($data);

            $distribution = Distribution::query()->create([
                'representative_id' => $rep->getKey(),
                'type' => $data['type'],
                'distributed_on' => $data['distributed_on'],
                'note' => $data['note'] ?? null,
                'created_by' => $user->getKey(),
            ]);

            foreach ($items as $item) {
                if ($issue) {
                    if ($item->status !== StockItem::IN_WAREHOUSE) {
                        throw ValidationException::withMessages(['items' => ["Suit {$item->barcode} is not in the warehouse."]]);
                    }

                    $item->update(['status' => StockItem::WITH_REPRESENTATIVE, 'representative_id' => $rep->getKey()]);
                } else {
                    if ($item->status !== StockItem::WITH_REPRESENTATIVE || (int) $item->representative_id !== $rep->getKey()) {
                        throw ValidationException::withMessages(['items' => ["Suit {$item->barcode} is not with {$rep->name}."]]);
                    }

                    $item->update(['status' => StockItem::IN_WAREHOUSE, 'representative_id' => null]);
                }

                DistributionItem::query()->create(['distribution_id' => $distribution->getKey(), 'stock_item_id' => $item->getKey()]);
                $this->stock->record($issue ? 'issued' : 'returned', $item, [
                    'representative_id' => $rep->getKey(),
                    'reference_type' => 'distribution',
                    'reference_id' => $distribution->getKey(),
                    'user_id' => $user->getKey(),
                ]);
            }

            return $this->find($distribution->getKey());
        });
    }

    /**
     * The suits named by ids or scanned barcodes, locked for the update.
     *
     * @param  array<string, mixed>  $data
     * @return Collection<int, StockItem>
     */
    private function resolve(array $data)
    {
        $ids = array_values(array_unique(array_map('intval', $data['stock_item_ids'] ?? [])));
        $barcodes = array_values(array_unique(array_map('strval', $data['barcodes'] ?? [])));

        $items = StockItem::query()
            ->where(fn (Builder $q) => $q->whereIn('id', $ids)->orWhereIn('barcode', $barcodes))
            ->lockForUpdate()
            ->get();

        $missingIds = array_diff($ids, $items->pluck('id')->all());
        $missingCodes = array_diff($barcodes, $items->pluck('barcode')->all());

        if ($missingIds !== [] || $missingCodes !== [] || $items->isEmpty()) {
            $names = array_merge(array_map(fn ($id) => "#$id", $missingIds), $missingCodes);

            throw ValidationException::withMessages([
                'items' => ['Not found: '.implode(', ', $names ?: ['no suits given']).'.'],
            ]);
        }

        return $items;
    }
}
