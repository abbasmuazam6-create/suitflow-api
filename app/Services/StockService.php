<?php

namespace App\Services;

use App\Models\Fabric;
use App\Models\Product;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Support\Features;
use App\Support\LikePattern;
use App\Support\Quantity;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Finished suits (one row each, with a barcode), fabric on hand, and the
 * movement log that records every change.
 */
class StockService
{
    public function __construct(
        private readonly BarcodeService $barcodes,
        private readonly TenantContext $tenant,
    ) {}

    /**
     * Log a movement of a suit or of fabric.
     *
     * @param  array{representative_id?: ?int, reference_type?: ?string, reference_id?: ?int, note?: ?string, user_id?: ?int, quantity?: int, fabric_id?: ?int}  $extra
     */
    public function record(string $type, ?StockItem $item, array $extra = []): StockMovement
    {
        return StockMovement::query()->create(array_merge([
            'stock_item_id' => $item?->getKey(),
            'type' => $type,
            'quantity' => Quantity::SCALE,
        ], $extra));
    }

    /**
     * Add one suit to the warehouse with a barcode.
     *
     * @param  array{size?: ?string, color?: ?string, barcode?: ?string, received_on?: mixed}  $attributes
     */
    public function receive(
        Product $product,
        int $costPrice,
        int $sellingPrice,
        array $attributes,
        string $source,
        ?int $sourceId,
        ?int $userId,
    ): StockItem {
        $item = StockItem::query()->create([
            'product_id' => $product->getKey(),
            'barcode' => $attributes['barcode'] ?? $this->barcodes->next(),
            'cost_price' => $costPrice,
            'selling_price' => $sellingPrice,
            'status' => StockItem::IN_WAREHOUSE,
            'size' => $attributes['size'] ?? null,
            'color' => $attributes['color'] ?? null,
            'source' => $source,
            'source_id' => $sourceId,
            'received_on' => $attributes['received_on'] ?? now()->toDateString(),
        ]);

        $this->record('received', $item, [
            'reference_type' => $source,
            'reference_id' => $sourceId,
            'user_id' => $userId,
        ]);

        return $item;
    }

    /**
     * The suits a request names: explicit ids and scanned barcodes, plus
     * "N of this product" lines, which take the oldest suits in the given
     * state (so a business that does not use barcodes never has to type one).
     * Everything is locked for the update; if any suit is missing or there are
     * not enough, the whole request is refused.
     *
     * @param  array<string, mixed>  $data  stock_item_ids, barcodes, lines[{product_id, quantity}]
     * @return Collection<int, StockItem>
     */
    public function lockSelection(array $data, string $status, ?int $representativeId = null): Collection
    {
        $items = $this->lockMany($data['stock_item_ids'] ?? [], $data['barcodes'] ?? []);

        foreach ($data['lines'] ?? [] as $line) {
            $need = (int) $line['quantity'];
            $picked = StockItem::query()
                ->where('product_id', (int) $line['product_id'])
                ->where('status', $status)
                ->when($status === StockItem::WITH_REPRESENTATIVE, fn (Builder $q) => $q->where('representative_id', $representativeId))
                ->whereNotIn('id', $items->pluck('id')->all())
                ->orderBy('id')
                ->limit($need)
                ->lockForUpdate()
                ->get();

            if ($picked->count() < $need) {
                $name = Product::query()->whereKey((int) $line['product_id'])->value('name') ?? '#'.$line['product_id'];

                throw ValidationException::withMessages([
                    'lines' => ["Only {$picked->count()} of {$name} available, but {$need} requested."],
                ]);
            }

            $items = $items->concat($picked);
        }

        if ($items->isEmpty()) {
            throw ValidationException::withMessages(['items' => ['Choose at least one suit.']]);
        }

        return $items->values();
    }

    /**
     * The suits named by ids or scanned barcodes, locked for the update. Every
     * one must exist in this business or the whole request is refused.
     *
     * @param  list<int|string>  $ids
     * @param  list<string>  $barcodes
     * @return Collection<int, StockItem>
     */
    public function lockMany(array $ids, array $barcodes): Collection
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $barcodes = array_values(array_unique(array_map('strval', $barcodes)));

        if ($ids === [] && $barcodes === []) {
            return new Collection;
        }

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

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, StockItem>
     */
    public function paginateItems(array $filters, int $perPage = 25): LengthAwarePaginator
    {
        return StockItem::query()
            ->with('product')
            ->when($filters['status'] ?? null, fn (Builder $q, $v) => $q->where('status', $v))
            ->when($filters['product_id'] ?? null, fn (Builder $q, $v) => $q->where('product_id', $v))
            ->when($filters['representative_id'] ?? null, fn (Builder $q, $v) => $q->where('representative_id', $v))
            ->when($filters['own_representative_id'] ?? null, fn (Builder $q, $v) => $q->where('representative_id', $v)->where('status', StockItem::WITH_REPRESENTATIVE))
            ->when($filters['q'] ?? null, fn (Builder $q, $v) => $q->where('barcode', 'like', LikePattern::contains((string) $v)))
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function findItem(int $id, ?int $ownRepresentativeId = null): StockItem
    {
        return StockItem::query()->with('product')
            ->when($ownRepresentativeId !== null, fn (Builder $q) => $q->where('representative_id', $ownRepresentativeId)->where('status', StockItem::WITH_REPRESENTATIVE))
            ->findOrFail($id);
    }

    public function findByBarcode(string $barcode, ?int $ownRepresentativeId = null): StockItem
    {
        return StockItem::query()->with('product')->where('barcode', $barcode)
            ->when($ownRepresentativeId !== null, fn (Builder $q) => $q->where('representative_id', $ownRepresentativeId)->where('status', StockItem::WITH_REPRESENTATIVE))
            ->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateItem(StockItem $item, array $data): StockItem
    {
        $item->fill($data)->save();

        return $item->load('product');
    }

    /**
     * Take suits out of stock with a reason. Only suits in the warehouse.
     *
     * @param  list<int>  $ids
     * @return Collection<int, StockItem>
     */
    public function writeOff(array $ids, string $reason, ?int $userId): Collection
    {
        $this->tenant->requireFeature(Features::STOCK_WRITE_OFFS);

        return DB::transaction(function () use ($ids, $reason, $userId): Collection {
            $items = StockItem::query()->whereIn('id', $ids)->lockForUpdate()->get();

            if ($items->count() !== count(array_unique($ids))) {
                throw ValidationException::withMessages(['ids' => ['Some suits were not found.']]);
            }

            foreach ($items as $item) {
                if ($item->status !== StockItem::IN_WAREHOUSE) {
                    throw ValidationException::withMessages([
                        'ids' => ["Suit {$item->barcode} is not in the warehouse. Return it first."],
                    ]);
                }

                $item->update(['status' => StockItem::WRITTEN_OFF, 'write_off_reason' => $reason]);
                $this->record('written_off', $item, ['note' => $reason, 'user_id' => $userId]);
            }

            return $items->load('product');
        });
    }

    /**
     * @param  list<int>  $ids
     * @return list<array{barcode: string, product: string, selling_price: int, size: ?string, color: ?string}>
     */
    public function labels(array $ids): array
    {
        $this->tenant->requireFeature(Features::BARCODE_LABELS);

        return StockItem::query()->with('product')->whereIn('id', $ids)->orderBy('id')->get()
            ->map(fn (StockItem $item) => [
                'barcode' => $item->barcode,
                'product' => $item->product->name,
                'selling_price' => $item->selling_price,
                'size' => $item->size,
                'color' => $item->color,
            ])->all();
    }

    /**
     * Counts and values per status and per product (warehouse and with
     * representatives).
     *
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $byStatus = StockItem::query()
            ->selectRaw('status, count(*) as items, coalesce(sum(cost_price), 0) as cost, coalesce(sum(selling_price), 0) as price')
            ->groupBy('status')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->status => [
                'items' => (int) $row->items,
                'cost_value' => (int) $row->cost,
                'selling_value' => (int) $row->price,
            ]])->all();

        $byProduct = StockItem::query()
            ->join('products', 'products.id', '=', 'stock_items.product_id')
            ->whereIn('stock_items.status', [StockItem::IN_WAREHOUSE, StockItem::WITH_REPRESENTATIVE])
            ->selectRaw('products.id as product_id, products.name as name, stock_items.status as status, count(*) as items')
            ->groupBy('products.id', 'products.name', 'stock_items.status')
            ->orderBy('products.name')
            ->get()
            ->groupBy('product_id')
            ->map(fn ($rows) => [
                'product_id' => (int) $rows->first()->product_id,
                'name' => $rows->first()->name,
                'in_warehouse' => (int) ($rows->firstWhere('status', StockItem::IN_WAREHOUSE)->items ?? 0),
                'with_representatives' => (int) ($rows->firstWhere('status', StockItem::WITH_REPRESENTATIVE)->items ?? 0),
            ])->values()->all();

        $fabrics = Fabric::query()->where('is_active', true)->orderBy('name')->get()
            ->map(fn (Fabric $fabric) => [
                'fabric_id' => $fabric->id,
                'name' => $fabric->name,
                'unit' => $fabric->unit,
                'quantity' => Quantity::format($fabric->quantity),
            ])->all();

        return ['by_status' => $byStatus, 'by_product' => $byProduct, 'fabrics' => $fabrics];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, StockMovement>
     */
    public function movements(array $filters, int $perPage = 25): LengthAwarePaginator
    {
        return StockMovement::query()
            ->with('stockItem')
            ->when($filters['stock_item_id'] ?? null, fn (Builder $q, $v) => $q->where('stock_item_id', $v))
            ->when($filters['fabric_id'] ?? null, fn (Builder $q, $v) => $q->where('fabric_id', $v))
            ->when($filters['type'] ?? null, fn (Builder $q, $v) => $q->where('type', $v))
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * Bring fabric into stock, keeping a weighted average cost.
     */
    public function addFabric(Fabric $fabric, int $quantity, int $unitCost, ?int $purchaseId, ?int $userId): Fabric
    {
        $total = $fabric->quantity + $quantity;

        if ($total > 0) {
            $value = $fabric->quantity * $fabric->average_cost + $quantity * $unitCost;
            $fabric->average_cost = intdiv($value + intdiv($total, 2), $total);
        }

        $fabric->quantity = $total;
        $fabric->save();

        $this->record('fabric_in', null, [
            'fabric_id' => $fabric->getKey(),
            'quantity' => $quantity,
            'reference_type' => $purchaseId === null ? null : 'purchase',
            'reference_id' => $purchaseId,
            'user_id' => $userId,
        ]);

        return $fabric;
    }

    /**
     * Take fabric out of stock (issued to production, returned, adjusted).
     */
    public function removeFabric(Fabric $fabric, int $quantity, string $type, ?string $referenceType, ?int $referenceId, ?string $note, ?int $userId): Fabric
    {
        $locked = Fabric::query()->lockForUpdate()->findOrFail($fabric->getKey());

        if ($locked->quantity < $quantity) {
            throw ValidationException::withMessages([
                'quantity' => ["Only {$this->formatted($locked->quantity)} {$locked->unit} of {$locked->name} is in stock."],
            ]);
        }

        $locked->quantity -= $quantity;
        $locked->save();

        $this->record($type, null, [
            'fabric_id' => $locked->getKey(),
            'quantity' => -$quantity,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'note' => $note,
            'user_id' => $userId,
        ]);

        return $locked;
    }

    /**
     * Correct the fabric on hand: a positive delta adds, a negative removes.
     */
    public function adjustFabric(Fabric $fabric, int $delta, string $reason, ?int $userId): Fabric
    {
        return DB::transaction(function () use ($fabric, $delta, $reason, $userId): Fabric {
            if ($delta >= 0) {
                $locked = Fabric::query()->lockForUpdate()->findOrFail($fabric->getKey());
                $locked->quantity += $delta;
                $locked->save();
                $this->record('adjusted', null, [
                    'fabric_id' => $locked->getKey(),
                    'quantity' => $delta,
                    'note' => $reason,
                    'user_id' => $userId,
                ]);

                return $locked;
            }

            return $this->removeFabric($fabric, -$delta, 'adjusted', null, null, $reason, $userId);
        });
    }

    private function formatted(int $quantity): string
    {
        return Quantity::format($quantity);
    }
}
