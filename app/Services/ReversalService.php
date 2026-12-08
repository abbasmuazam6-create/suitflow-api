<?php

namespace App\Services;

use App\Models\BatchFabricIssue;
use App\Models\BatchStageEntry;
use App\Models\Customer;
use App\Models\Distribution;
use App\Models\DistributionItem;
use App\Models\Fabric;
use App\Models\ProductionBatch;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Representative;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Support\Quantity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deleting and editing records that moved stock or balances (sales,
 * purchases, distributions, production batches). Every action first works out
 * what it would change: `impact()` returns those effects and any blockers
 * without touching anything, and the real action returns the same effects so
 * the app can warn the person before and after.
 *
 * Deleting puts everything back as if the record had never been made. If later
 * work depends on it (a suit from a purchase was already sold, say) the action
 * is refused with the reason and the person must undo that first.
 */
class ReversalService
{
    public function __construct(
        private readonly StockService $stock,
        private readonly CustomerAccountService $accounts,
    ) {}

    // ---------------------------------------------------------------- sales

    /**
     * @return array{can_delete: bool, blockers: list<string>, effects: list<string>}
     */
    public function saleImpact(int $id, ?int $own): array
    {
        return $this->saleAnalysis($this->saleQuery($id, $own, false))['report'];
    }

    /**
     * @return array{effects: list<string>}
     */
    public function deleteSale(int $id, ?int $own, User $user): array
    {
        return DB::transaction(function () use ($id, $own, $user): array {
            $analysis = $this->saleAnalysis($this->saleQuery($id, $own, true));
            $this->refuseIfBlocked($analysis['report']);

            /** @var Sale $sale */
            $sale = $analysis['sale'];

            foreach ($analysis['restore'] as $item) {
                $item->update($sale->representative_id === null
                    ? ['status' => StockItem::IN_WAREHOUSE, 'representative_id' => null]
                    : ['status' => StockItem::WITH_REPRESENTATIVE, 'representative_id' => $sale->representative_id]);
                $this->stock->record('sale_voided', $item, [
                    'representative_id' => $sale->representative_id,
                    'reference_type' => 'sale',
                    'reference_id' => $sale->getKey(),
                    'user_id' => $user->getKey(),
                ]);
            }

            $returnIds = SaleReturn::query()->where('sale_id', $sale->getKey())->pluck('id')->all();
            SaleReturnItem::query()->whereIn('sale_return_id', $returnIds)->delete();
            SaleReturn::query()->whereIn('id', $returnIds)->delete();
            SaleItem::query()->where('sale_id', $sale->getKey())->delete();
            $sale->delete();

            return ['effects' => $analysis['report']['effects']];
        });
    }

    /**
     * Edit what does not move stock: date, note, customer (credit sales) and
     * the amount paid (credit sales).
     *
     * @param  array<string, mixed>  $data
     * @return array{0: Sale, 1: list<string>}
     */
    public function updateSale(int $id, array $data, ?int $own): array
    {
        return DB::transaction(function () use ($id, $data, $own): array {
            $sale = $this->saleQuery($id, $own, true);
            $effects = [];
            $oldCustomer = $sale->customer_id;
            $before = $oldCustomer === null ? 0 : $this->accounts->balance($oldCustomer);

            if (array_key_exists('customer_id', $data) && $data['customer_id'] !== $oldCustomer) {
                if ($data['customer_id'] === null && $sale->payment_type === Sale::CREDIT) {
                    throw ValidationException::withMessages(['customer_id' => ['A credit sale needs a customer.']]);
                }

                $customer = $data['customer_id'] === null ? null : Customer::query()->findOrFail((int) $data['customer_id']);

                if ($customer !== null && $own !== null && (int) $customer->representative_id !== $own) {
                    throw ValidationException::withMessages(['customer_id' => ['This customer is not yours.']]);
                }

                $sale->customer_id = $customer?->getKey();
                SaleReturn::query()->where('sale_id', $sale->getKey())->update(['customer_id' => $sale->customer_id]);
                $effects[] = $customer === null
                    ? 'The sale becomes a walk-in sale.'
                    : "The sale moves to {$customer->name}'s account.";
            }

            if (array_key_exists('paid', $data) && (int) $data['paid'] !== $sale->paid) {
                $paid = (int) $data['paid'];

                if ($sale->payment_type !== Sale::CREDIT) {
                    throw ValidationException::withMessages(['paid' => ['A cash sale is always paid in full.']]);
                }

                if ($paid < 0 || $paid > $sale->total) {
                    throw ValidationException::withMessages(['paid' => ['The amount paid must be between 0 and the total.']]);
                }

                $effects[] = 'Paid changes from '.$this->money($sale->paid).' to '.$this->money($paid).'; the customer owes '.$this->money(abs($paid - $sale->paid)).($paid > $sale->paid ? ' less.' : ' more.');
                if ($sale->representative_id !== null) {
                    $effects[] = 'The representative\'s collected cash is recalculated.';
                }
                $sale->paid = $paid;
            }

            foreach (['sold_on', 'note'] as $field) {
                if (array_key_exists($field, $data)) {
                    $sale->{$field} = $data[$field];
                }
            }

            $sale->save();

            foreach (array_unique(array_filter([$oldCustomer, $sale->customer_id])) as $customerId) {
                $name = Customer::query()->whereKey($customerId)->value('name');
                $after = $this->accounts->balance($customerId);
                $was = $customerId === $oldCustomer ? $before : 0;
                if ($customerId !== $oldCustomer || $after !== $before) {
                    $effects[] = "{$name} now owes ".$this->money($after).($customerId === $oldCustomer ? ' (was '.$this->money($was).').' : '.');
                }
            }

            return [$this->saleQuery($sale->getKey(), $own, false), $effects];
        });
    }

    private function saleQuery(int $id, ?int $own, bool $lock): Sale
    {
        return Sale::query()
            ->when($own !== null, fn (Builder $q) => $q->where('representative_id', $own))
            ->when($lock, fn (Builder $q) => $q->lockForUpdate())
            ->findOrFail($id);
    }

    /**
     * @return array{sale: Sale, restore: list<StockItem>, report: array{can_delete: bool, blockers: list<string>, effects: list<string>}}
     */
    private function saleAnalysis(Sale $sale): array
    {
        $blockers = [];
        $effects = [];
        $restore = [];

        $lines = SaleItem::query()->where('sale_id', $sale->getKey())->get();
        $items = StockItem::query()->whereIn('id', $lines->pluck('stock_item_id'))->get()->keyBy('id');

        foreach ($lines->where('returned', false) as $line) {
            $item = $items[$line->stock_item_id] ?? null;

            if ($item === null || $item->status !== StockItem::SOLD) {
                $blockers[] = 'Suit '.($item?->barcode ?? '#'.$line->stock_item_id).' is no longer marked as sold, so this sale cannot be undone.';

                continue;
            }

            $restore[] = $item;
        }

        $holder = $sale->representative_id === null
            ? 'the warehouse'
            : (Representative::query()->whereKey($sale->representative_id)->value('name') ?? 'the representative');

        if ($restore !== []) {
            $effects[] = count($restore).' suit(s) go back to '.$holder.'.';
        }

        $returns = SaleReturn::query()->where('sale_id', $sale->getKey())->get();
        if ($returns->isNotEmpty()) {
            $effects[] = $returns->count().' return(s) recorded on this sale are removed (credit '.$this->money((int) $returns->sum('credit_amount')).', refunded '.$this->money((int) $returns->sum('refund_amount')).'). The returned suits stay in stock.';
        }

        if ($sale->customer_id === null) {
            $effects[] = 'Walk-in cash of '.$this->money($sale->paid).' is removed from sales and takings.';
        } else {
            $customer = Customer::query()->find($sale->customer_id);
            $now = $this->accounts->balance($sale->customer_id);
            $net = ($sale->total - $sale->paid) - (int) $returns->sum(fn ($r) => $r->credit_amount - $r->refund_amount);
            $effects[] = ($customer?->name ?? 'The customer').' owes '.$this->money(abs($net)).($net >= 0 ? ' less' : ' more').' (from '.$this->money($now).' to '.$this->money($now - $net).').';
        }

        if ($sale->representative_id !== null) {
            $effects[] = "{$holder}'s sales, collected cash ".$this->money($sale->paid).' and commission are recalculated.';
        }

        $effects[] = 'Sales totals and profit figures drop by '.$this->money($sale->total).'.';

        return [
            'sale' => $sale,
            'restore' => $restore,
            'report' => ['can_delete' => $blockers === [], 'blockers' => $blockers, 'effects' => $effects],
        ];
    }

    // ------------------------------------------------------------ purchases

    /**
     * @return array{can_delete: bool, blockers: list<string>, effects: list<string>}
     */
    public function purchaseImpact(int $id): array
    {
        return $this->purchaseAnalysis($this->purchaseQuery($id, false))['report'];
    }

    /**
     * @return array{effects: list<string>}
     */
    public function deletePurchase(int $id, User $user): array
    {
        return DB::transaction(function () use ($id, $user): array {
            $analysis = $this->purchaseAnalysis($this->purchaseQuery($id, true));
            $this->refuseIfBlocked($analysis['report']);

            /** @var Purchase $purchase */
            $purchase = $analysis['purchase'];

            foreach ($analysis['fabrics'] as $fabricId => $quantity) {
                $fabric = Fabric::query()->lockForUpdate()->findOrFail($fabricId);
                $this->stock->removeFabric($fabric, $quantity, 'fabric_out', 'purchase', $purchase->getKey(), 'Purchase deleted', $user->getKey());
            }

            $suitIds = array_map(fn (StockItem $item) => $item->getKey(), $analysis['suits']);
            StockMovement::query()->whereIn('stock_item_id', $suitIds)->delete();
            StockItem::query()->whereIn('id', $suitIds)->delete();

            SupplierPayment::query()->where('purchase_id', $purchase->getKey())->delete();
            PurchaseItem::query()->where('purchase_id', $purchase->getKey())->delete();
            $purchase->delete();

            return ['effects' => $analysis['report']['effects']];
        });
    }

    /**
     * Edit the details that do not move stock or money. Quantities, prices and
     * payments are changed by deleting and re-entering, or by adding a payment.
     *
     * @param  array<string, mixed>  $data
     */
    public function updatePurchase(int $id, array $data): Purchase
    {
        $purchase = $this->purchaseQuery($id, false);
        $purchase->fill(array_intersect_key($data, array_flip(['reference', 'purchased_on', 'notes'])))->save();

        return $purchase->load(['supplier', 'items.fabric', 'items.product']);
    }

    private function purchaseQuery(int $id, bool $lock): Purchase
    {
        return Purchase::query()->when($lock, fn (Builder $q) => $q->lockForUpdate())->findOrFail($id);
    }

    /**
     * @return array{purchase: Purchase, fabrics: array<int, int>, suits: list<StockItem>, report: array{can_delete: bool, blockers: list<string>, effects: list<string>}}
     */
    private function purchaseAnalysis(Purchase $purchase): array
    {
        $blockers = [];
        $effects = [];
        $fabrics = [];

        $items = PurchaseItem::query()->where('purchase_id', $purchase->getKey())->get();

        foreach ($items->whereNotNull('fabric_id') as $line) {
            $fabrics[$line->fabric_id] = ($fabrics[$line->fabric_id] ?? 0) + $line->quantity;
        }

        foreach ($fabrics as $fabricId => $quantity) {
            $fabric = Fabric::query()->find($fabricId);

            if ($fabric === null || $fabric->quantity < $quantity) {
                $left = Quantity::format($fabric?->quantity ?? 0);
                $blockers[] = 'Only '.$left.' '.($fabric?->unit ?? '').' of '.($fabric?->name ?? 'this fabric').' is left, but this purchase added '.Quantity::format($quantity).'. Some was already used; undo those batches first.';
            } else {
                $effects[] = "{$fabric->name} stock goes down by ".Quantity::format($quantity)." {$fabric->unit} (from ".Quantity::format($fabric->quantity).' to '.Quantity::format($fabric->quantity - $quantity).').';
            }
        }

        $suits = StockItem::query()->where('source', 'purchase')->where('source_id', $purchase->getKey())->get()->all();

        foreach ($suits as $suit) {
            if ($suit->status !== StockItem::IN_WAREHOUSE) {
                $blockers[] = "Suit {$suit->barcode} from this purchase is no longer in the warehouse (".str_replace('_', ' ', $suit->status).'), so the purchase cannot be deleted.';
            }
        }

        if ($suits !== []) {
            $effects[] = count($suits).' suit(s) are removed from the warehouse.';
        }

        $payments = SupplierPayment::query()->where('purchase_id', $purchase->getKey())->get();
        $supplier = $purchase->supplier()->first();
        $owed = $purchase->total - (int) $payments->sum('amount');

        if ($payments->isNotEmpty()) {
            $effects[] = $payments->count().' payment(s) of '.$this->money((int) $payments->sum('amount')).' to the supplier are removed.';
        }

        $effects[] = ($supplier?->name ?? 'The supplier').' account goes '.($owed >= 0 ? 'down' : 'up').' by '.$this->money(abs($owed)).'.';
        $effects[] = 'Purchase totals and stock values drop by '.$this->money($purchase->total).'.';

        return [
            'purchase' => $purchase,
            'fabrics' => $fabrics,
            'suits' => $suits,
            'report' => ['can_delete' => $blockers === [], 'blockers' => $blockers, 'effects' => $effects],
        ];
    }

    // -------------------------------------------------------- distributions

    /**
     * @return array{can_delete: bool, blockers: list<string>, effects: list<string>}
     */
    public function distributionImpact(int $id): array
    {
        return $this->distributionAnalysis($this->distributionQuery($id, false))['report'];
    }

    /**
     * @return array{effects: list<string>}
     */
    public function deleteDistribution(int $id, User $user): array
    {
        return DB::transaction(function () use ($id, $user): array {
            $analysis = $this->distributionAnalysis($this->distributionQuery($id, true));
            $this->refuseIfBlocked($analysis['report']);

            /** @var Distribution $distribution */
            $distribution = $analysis['distribution'];
            $issue = $distribution->type === Distribution::ISSUE;

            foreach ($analysis['items'] as $item) {
                $item->update($issue
                    ? ['status' => StockItem::IN_WAREHOUSE, 'representative_id' => null]
                    : ['status' => StockItem::WITH_REPRESENTATIVE, 'representative_id' => $distribution->representative_id]);
                $this->stock->record($issue ? 'returned' : 'issued', $item, [
                    'representative_id' => $distribution->representative_id,
                    'reference_type' => 'distribution_voided',
                    'reference_id' => $distribution->getKey(),
                    'note' => 'Distribution deleted',
                    'user_id' => $user->getKey(),
                ]);
            }

            DistributionItem::query()->where('distribution_id', $distribution->getKey())->delete();
            $distribution->delete();

            return ['effects' => $analysis['report']['effects']];
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateDistribution(int $id, array $data): Distribution
    {
        $distribution = $this->distributionQuery($id, false);
        $distribution->fill(array_intersect_key($data, array_flip(['distributed_on', 'note'])))->save();

        return $distribution->load(['representative', 'items.stockItem.product'])->loadCount('items');
    }

    private function distributionQuery(int $id, bool $lock): Distribution
    {
        return Distribution::query()->when($lock, fn (Builder $q) => $q->lockForUpdate())->findOrFail($id);
    }

    /**
     * @return array{distribution: Distribution, items: list<StockItem>, report: array{can_delete: bool, blockers: list<string>, effects: list<string>}}
     */
    private function distributionAnalysis(Distribution $distribution): array
    {
        $issue = $distribution->type === Distribution::ISSUE;
        $rep = Representative::query()->find($distribution->representative_id);
        $name = $rep?->name ?? 'the representative';
        $ids = DistributionItem::query()->where('distribution_id', $distribution->getKey())->pluck('stock_item_id');
        $items = StockItem::query()->whereIn('id', $ids)->get();
        $blockers = [];

        foreach ($items as $item) {
            $ok = $issue
                ? $item->status === StockItem::WITH_REPRESENTATIVE && (int) $item->representative_id === (int) $distribution->representative_id
                : $item->status === StockItem::IN_WAREHOUSE;

            if (! $ok) {
                $blockers[] = $issue
                    ? "Suit {$item->barcode} is no longer with {$name} (".str_replace('_', ' ', $item->status).'), so this issue cannot be undone.'
                    : "Suit {$item->barcode} has left the warehouse again (".str_replace('_', ' ', $item->status).'), so this return cannot be undone.';
            }
        }

        $effects = [
            $issue
                ? "{$items->count()} suit(s) go back from {$name} to the warehouse."
                : "{$items->count()} suit(s) go back from the warehouse to {$name}.",
            $issue
                ? "{$name}'s stock and the value they hold go down."
                : "{$name}'s stock and the value they hold go up.",
        ];

        return [
            'distribution' => $distribution,
            'items' => $items->all(),
            'report' => ['can_delete' => $blockers === [], 'blockers' => $blockers, 'effects' => $effects],
        ];
    }

    // -------------------------------------------------------------- batches

    /**
     * @return array{can_delete: bool, blockers: list<string>, effects: list<string>}
     */
    public function batchImpact(int $id): array
    {
        return $this->batchAnalysis($this->batchQuery($id, false))['report'];
    }

    /**
     * @return array{effects: list<string>}
     */
    public function deleteBatch(int $id, User $user): array
    {
        return DB::transaction(function () use ($id, $user): array {
            $analysis = $this->batchAnalysis($this->batchQuery($id, true));
            $this->refuseIfBlocked($analysis['report']);

            /** @var ProductionBatch $batch */
            $batch = $analysis['batch'];

            foreach ($analysis['fabrics'] as $fabricId => $line) {
                $fabric = Fabric::query()->lockForUpdate()->findOrFail($fabricId);
                $this->stock->addFabric($fabric, $line['quantity'], $line['unit_cost'], null, $user->getKey());
            }

            $suitIds = array_map(fn (StockItem $item) => $item->getKey(), $analysis['suits']);
            StockMovement::query()->whereIn('stock_item_id', $suitIds)->delete();
            StockItem::query()->whereIn('id', $suitIds)->delete();

            BatchFabricIssue::query()->where('production_batch_id', $batch->getKey())->delete();
            BatchStageEntry::query()->where('production_batch_id', $batch->getKey())->delete();
            $batch->delete();

            return ['effects' => $analysis['report']['effects']];
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateBatch(int $id, array $data): ProductionBatch
    {
        $batch = $this->batchQuery($id, false);
        $batch->fill(array_intersect_key($data, array_flip(['started_on', 'notes'])))->save();

        return $batch->load(['product', 'fabricIssues.fabric', 'stageEntries.stage']);
    }

    private function batchQuery(int $id, bool $lock): ProductionBatch
    {
        return ProductionBatch::query()->when($lock, fn (Builder $q) => $q->lockForUpdate())->findOrFail($id);
    }

    /**
     * @return array{batch: ProductionBatch, fabrics: array<int, array{quantity: int, unit_cost: int}>, suits: list<StockItem>, report: array{can_delete: bool, blockers: list<string>, effects: list<string>}}
     */
    private function batchAnalysis(ProductionBatch $batch): array
    {
        $blockers = [];
        $effects = [];
        $fabrics = [];

        // A cancelled batch already gave its fabric back.
        if ($batch->status !== ProductionBatch::CANCELLED) {
            foreach (BatchFabricIssue::query()->where('production_batch_id', $batch->getKey())->get() as $issue) {
                $fabrics[$issue->fabric_id] = [
                    'quantity' => ($fabrics[$issue->fabric_id]['quantity'] ?? 0) + $issue->quantity,
                    'unit_cost' => $issue->unit_cost,
                ];
            }
        }

        foreach ($fabrics as $fabricId => $line) {
            $fabric = Fabric::query()->find($fabricId);
            $effects[] = ($fabric?->name ?? 'Fabric').' stock goes up by '.Quantity::format($line['quantity']).' '.($fabric?->unit ?? '').'.';
        }

        $suits = StockItem::query()->where('source', 'production')->where('source_id', $batch->getKey())->get()->all();

        foreach ($suits as $suit) {
            if ($suit->status !== StockItem::IN_WAREHOUSE) {
                $blockers[] = "Suit {$suit->barcode} from this batch is no longer in the warehouse (".str_replace('_', ' ', $suit->status).'), so the batch cannot be deleted.';
            }
        }

        if ($suits !== []) {
            $effects[] = count($suits).' finished suit(s) are removed from the warehouse.';
        }

        $labour = (int) BatchStageEntry::query()->where('production_batch_id', $batch->getKey())->sum('cost');
        $entries = BatchStageEntry::query()->where('production_batch_id', $batch->getKey())->count();

        if ($entries > 0) {
            $effects[] = "{$entries} stage record(s) and labour cost of ".$this->money($labour).' are removed.';
        }

        if ($effects === []) {
            $effects[] = 'The batch is removed. No stock changes.';
        }

        return [
            'batch' => $batch,
            'fabrics' => $fabrics,
            'suits' => $suits,
            'report' => ['can_delete' => $blockers === [], 'blockers' => $blockers, 'effects' => $effects],
        ];
    }

    // --------------------------------------------------------------- shared

    /**
     * @param  array{can_delete: bool, blockers: list<string>, effects: list<string>}  $report
     */
    private function refuseIfBlocked(array $report): void
    {
        if (! $report['can_delete']) {
            throw ValidationException::withMessages(['id' => $report['blockers']]);
        }
    }

    private function money(int $amount): string
    {
        return number_format($amount);
    }
}
