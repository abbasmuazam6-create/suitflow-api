<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\StockItem;
use App\Models\User;
use App\Support\Access\Permissions;
use App\Support\Features;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Selling suits (cash or credit) and taking them back.
 *
 * `$ownRepresentativeId` is set for a representative who only works with their
 * own customers and stock: the sale is then always theirs.
 */
class SaleService
{
    public function __construct(
        private readonly StockService $stock,
        private readonly CustomerAccountService $accounts,
        private readonly TenantContext $tenant,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Sale>
     */
    public function paginate(array $filters, ?int $ownRepresentativeId, int $perPage = 25): LengthAwarePaginator
    {
        return Sale::query()
            ->with('customer')
            ->withCount('items')
            ->when($ownRepresentativeId !== null, fn (Builder $q) => $q->where('representative_id', $ownRepresentativeId))
            ->when($filters['customer_id'] ?? null, fn (Builder $q, $v) => $q->where('customer_id', $v))
            ->when($filters['representative_id'] ?? null, fn (Builder $q, $v) => $q->where('representative_id', $v))
            ->when($filters['payment_type'] ?? null, fn (Builder $q, $v) => $q->where('payment_type', $v))
            ->when($filters['from'] ?? null, fn (Builder $q, $v) => $q->whereDate('sold_on', '>=', $v))
            ->when($filters['to'] ?? null, fn (Builder $q, $v) => $q->whereDate('sold_on', '<=', $v))
            ->orderByDesc('sold_on')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function find(int $id, ?int $ownRepresentativeId): Sale
    {
        return Sale::query()
            ->with(['customer', 'items.stockItem.product'])
            ->withCount('items')
            ->when($ownRepresentativeId !== null, fn (Builder $q) => $q->where('representative_id', $ownRepresentativeId))
            ->findOrFail($id);
    }

    /**
     * @return Collection<int, SaleReturn>
     */
    public function returnsOf(Sale $sale): Collection
    {
        return SaleReturn::query()->where('sale_id', $sale->getKey())->orderBy('id')->get();
    }

    /**
     * Record a sale. A repeated `client_uuid` returns the sale already saved.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: Sale, 1: bool} the sale and whether it was newly created
     */
    public function create(array $data, User $user, ?int $ownRepresentativeId): array
    {
        if (($uuid = $data['client_uuid'] ?? null) !== null && ($existing = Sale::query()->where('client_uuid', $uuid)->first())) {
            return [$this->find($existing->getKey(), $ownRepresentativeId), false];
        }

        $credit = ($data['payment_type'] ?? Sale::CASH) === Sale::CREDIT;
        $discount = (int) ($data['discount'] ?? 0);

        if ($credit) {
            $this->tenant->requireFeature(Features::CREDIT_SALES);

            if (($data['customer_id'] ?? null) === null) {
                throw ValidationException::withMessages(['payment_type' => ['A walk-in sale (no customer) must be paid in cash. Choose a customer for a credit sale.']]);
            }
        }

        if ($discount > 0) {
            $this->tenant->requireFeature(Features::DISCOUNTS);
            abort_unless($user->can(Permissions::SALES_DISCOUNT), 403, 'You do not have permission to give discounts.');
        }

        try {
            $id = DB::transaction(fn (): int => $this->store($data, $user, $ownRepresentativeId, $credit, $discount)->getKey());
        } catch (QueryException $e) {
            // The same upload arrived twice at once: the other one won.
            $existing = $uuid === null ? null : Sale::query()->where('client_uuid', $uuid)->first();

            if ($existing === null) {
                throw $e;
            }

            return [$this->find($existing->getKey(), $ownRepresentativeId), false];
        }

        return [$this->find($id, $ownRepresentativeId), true];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function store(array $data, User $user, ?int $own, bool $credit, int $discount): Sale
    {
        // No customer means a walk-in sale, which is always cash.
        $customer = ($data['customer_id'] ?? null) === null ? null : Customer::query()->findOrFail((int) $data['customer_id']);
        $repId = $own ?? ($data['representative_id'] ?? null);

        if ($customer !== null && $own !== null && (int) $customer->representative_id !== $own) {
            throw ValidationException::withMessages(['customer_id' => ['This customer is not yours.']]);
        }

        $items = $this->stock->lockSelection(
            $data,
            $repId === null ? StockItem::IN_WAREHOUSE : StockItem::WITH_REPRESENTATIVE,
            $repId === null ? null : (int) $repId,
        );

        foreach ($items as $item) {
            $available = $repId === null
                ? $item->status === StockItem::IN_WAREHOUSE
                : ($item->status === StockItem::WITH_REPRESENTATIVE && (int) $item->representative_id === (int) $repId);

            if (! $available) {
                throw ValidationException::withMessages(['items' => ["Suit {$item->barcode} is not available to sell."]]);
            }
        }

        $subtotal = (int) $items->sum('selling_price');

        if ($discount > $subtotal) {
            throw ValidationException::withMessages(['discount' => ['The discount is more than the price of the suits.']]);
        }

        $total = $subtotal - $discount;
        $paid = $credit ? (int) ($data['paid'] ?? 0) : $total;

        if ($paid < 0 || $paid > $total) {
            throw ValidationException::withMessages(['paid' => ['The amount paid must be between 0 and the total.']]);
        }

        if ($credit && $customer !== null && $this->tenant->featureEnabled(Features::CREDIT_LIMITS) && $customer->credit_limit !== null) {
            if ($this->accounts->balance($customer->getKey()) + ($total - $paid) > $customer->credit_limit) {
                throw ValidationException::withMessages(['customer_id' => ['This sale is over the customer\'s credit limit.']]);
            }
        }

        $sale = Sale::query()->create([
            'client_uuid' => $data['client_uuid'] ?? null,
            'customer_id' => $customer?->getKey(),
            'representative_id' => $repId,
            'sold_on' => $data['sold_on'],
            'payment_type' => $credit ? Sale::CREDIT : Sale::CASH,
            'subtotal' => $subtotal,
            'discount' => $discount,
            'total' => $total,
            'paid' => $paid,
            'note' => $data['note'] ?? null,
            'created_by' => $user->getKey(),
        ]);

        foreach ($items as $item) {
            SaleItem::query()->create([
                'sale_id' => $sale->getKey(),
                'stock_item_id' => $item->getKey(),
                'price' => $item->selling_price,
                'cost_price' => $item->cost_price,
            ]);
            $item->update(['status' => StockItem::SOLD]);
            $this->stock->record('sold', $item, [
                'representative_id' => $repId,
                'reference_type' => 'sale',
                'reference_id' => $sale->getKey(),
                'user_id' => $user->getKey(),
            ]);
        }

        return $sale;
    }

    /**
     * Take sold suits back. Their value (less the sale's share of discount)
     * lowers what the customer owes; `refund_amount` is cash paid out.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: SaleReturn, 1: bool}
     */
    public function recordReturn(int $saleId, array $data, User $user, ?int $own): array
    {
        $this->tenant->requireFeature(Features::SALE_RETURNS);

        if (($uuid = $data['client_uuid'] ?? null) !== null && ($existing = SaleReturn::query()->where('client_uuid', $uuid)->first())) {
            return [$existing, false];
        }

        $return = DB::transaction(function () use ($saleId, $data, $user, $own): SaleReturn {
            $sale = Sale::query()
                ->when($own !== null, fn (Builder $q) => $q->where('representative_id', $own))
                ->lockForUpdate()
                ->findOrFail($saleId);

            $lines = SaleItem::query()->where('sale_id', $sale->getKey())
                ->whereIn('id', array_map('intval', $data['sale_item_ids']))->lockForUpdate()->get();

            if ($lines->count() !== count(array_unique($data['sale_item_ids']))) {
                throw ValidationException::withMessages(['sale_item_ids' => ['Some suits are not part of this sale.']]);
            }

            if ($lines->contains('returned', true)) {
                throw ValidationException::withMessages(['sale_item_ids' => ['Some suits were already returned.']]);
            }

            $gross = (int) $lines->sum('price');
            $credit = $sale->subtotal > 0 ? intdiv($gross * $sale->total, $sale->subtotal) : 0;

            // What the customer has paid beyond the new, smaller total must go
            // back to them: the refund can never be less than that.
            $earlier = SaleReturn::query()->where('sale_id', $sale->getKey());
            $newTotal = $sale->total - (int) (clone $earlier)->sum('credit_amount') - $credit;
            $netPaid = $sale->paid - (int) (clone $earlier)->sum('refund_amount');
            $minimum = max(0, min($credit, $netPaid - $newTotal));
            $refund = (int) ($data['refund_amount'] ?? $minimum);

            if ($refund > $credit) {
                throw ValidationException::withMessages(['refund_amount' => ['The refund cannot be more than the value returned.']]);
            }

            if ($refund < $minimum) {
                throw ValidationException::withMessages(['refund_amount' => ["The customer has already paid for these suits, so the refund cannot be less than {$minimum}."]]);
            }

            $return = SaleReturn::query()->create([
                'client_uuid' => $data['client_uuid'] ?? null,
                'sale_id' => $sale->getKey(),
                'customer_id' => $sale->customer_id,
                'representative_id' => $sale->representative_id,
                'returned_on' => $data['returned_on'],
                'credit_amount' => $credit,
                'refund_amount' => $refund,
                'note' => $data['note'] ?? null,
                'created_by' => $user->getKey(),
            ]);

            foreach ($lines as $line) {
                $line->update(['returned' => true]);
                SaleReturnItem::query()->create(['sale_return_id' => $return->getKey(), 'sale_item_id' => $line->getKey()]);

                $item = StockItem::query()->lockForUpdate()->findOrFail($line->stock_item_id);
                $item->update($sale->representative_id === null
                    ? ['status' => StockItem::IN_WAREHOUSE]
                    : ['status' => StockItem::WITH_REPRESENTATIVE, 'representative_id' => $sale->representative_id]);
                $this->stock->record('sale_returned', $item, [
                    'representative_id' => $sale->representative_id,
                    'reference_type' => 'sale_return',
                    'reference_id' => $return->getKey(),
                    'user_id' => $user->getKey(),
                ]);
            }

            return $return;
        });

        return [$return, true];
    }
}
