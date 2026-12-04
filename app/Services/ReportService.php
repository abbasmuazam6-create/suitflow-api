<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Representative;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockItem;
use Illuminate\Database\Eloquent\Builder;

/**
 * Business reports as plain data, for the app to show or print.
 */
class ReportService
{
    public function __construct(
        private readonly CustomerAccountService $accounts,
        private readonly RepresentativeAccountService $repAccounts,
    ) {}

    /**
     * Sales in a period, in total and broken down by day, representative and suit.
     *
     * @return array<string, mixed>
     */
    public function sales(?string $from, ?string $to): array
    {
        $sales = fn () => Sale::query()
            ->when($from, fn (Builder $q, $v) => $q->whereDate('sold_on', '>=', $v))
            ->when($to, fn (Builder $q, $v) => $q->whereDate('sold_on', '<=', $v));

        $row = fn ($r) => ['sales' => (int) $r->sales, 'total' => (int) $r->total, 'paid' => (int) $r->paid, 'discount' => (int) $r->discount];
        $columns = 'COUNT(*) as sales, SUM(total) as total, SUM(paid) as paid, SUM(discount) as discount';

        $names = Representative::query()->pluck('name', 'id');

        $products = SaleItem::query()
            ->join('stock_items', 'stock_items.id', '=', 'sale_items.stock_item_id')
            ->join('products', 'products.id', '=', 'stock_items.product_id')
            ->whereIn('sale_items.sale_id', $sales()->select('id'))
            ->selectRaw('products.id as product_id, products.name as name, COUNT(*) as suits, SUM(sale_items.price) as amount')
            ->groupBy('products.id', 'products.name')->orderByDesc('amount')->get();

        return [
            'from' => $from,
            'to' => $to,
            'totals' => $row($sales()->selectRaw($columns)->first()),
            'by_day' => $sales()->selectRaw("sold_on as day, $columns")->groupBy('sold_on')->orderBy('sold_on')->get()
                ->map(fn ($r) => ['day' => substr((string) $r->day, 0, 10)] + $row($r))->all(),
            'by_representative' => $sales()->selectRaw("representative_id, $columns")->groupBy('representative_id')->get()
                ->map(fn ($r) => ['representative_id' => $r->representative_id, 'name' => $names[$r->representative_id] ?? null] + $row($r))->all(),
            'by_product' => $products->map(fn ($r) => ['product_id' => (int) $r->product_id, 'name' => $r->name, 'suits' => (int) $r->suits, 'amount' => (int) $r->amount])->all(),
        ];
    }

    /**
     * Suits by product and status, with the selling value.
     *
     * @return array<string, mixed>
     */
    public function stock(): array
    {
        $rows = StockItem::query()
            ->selectRaw('product_id, status, COUNT(*) as items, SUM(selling_price) as value')
            ->groupBy('product_id', 'status')->get();
        $products = Product::query()->pluck('name', 'id');

        $byProduct = [];

        foreach ($rows as $r) {
            $byProduct[$r->product_id] ??= ['product_id' => (int) $r->product_id, 'name' => $products[$r->product_id] ?? null, 'statuses' => []];
            $byProduct[$r->product_id]['statuses'][$r->status] = ['items' => (int) $r->items, 'value' => (int) $r->value];
        }

        $totals = [];

        foreach ($rows as $r) {
            $totals[$r->status] ??= ['items' => 0, 'value' => 0];
            $totals[$r->status]['items'] += (int) $r->items;
            $totals[$r->status]['value'] += (int) $r->value;
        }

        return ['totals' => $totals, 'by_product' => array_values($byProduct)];
    }

    /**
     * Customers who owe money, largest balance first.
     *
     * @return array<string, mixed>
     */
    public function receivables(?int $villageId, ?int $representativeId): array
    {
        $customers = Customer::query()
            ->when($villageId, fn (Builder $q, $v) => $q->where('village_id', $v))
            ->when($representativeId, fn (Builder $q, $v) => $q->where('representative_id', $v))
            ->get();
        $balances = $this->accounts->balances($customers->pluck('id')->map(fn ($id) => (int) $id)->all());

        $rows = $customers->map(fn (Customer $c) => [
            'customer_id' => $c->id, 'name' => $c->name, 'phone' => $c->phone,
            'village_id' => $c->village_id, 'representative_id' => $c->representative_id,
            'credit_limit' => $c->credit_limit, 'balance' => $balances[$c->id] ?? 0,
        ])->filter(fn (array $r) => $r['balance'] > 0)->sortByDesc('balance')->values();

        return ['total' => (int) $rows->sum('balance'), 'customers' => $rows->all()];
    }

    /**
     * Every representative's account side by side.
     *
     * @return array<string, mixed>
     */
    public function representatives(?string $from, ?string $to): array
    {
        $rows = Representative::query()->orderBy('name')->get()->map(function (Representative $rep) use ($from, $to): array {
            $a = $this->repAccounts->account($rep, $from, $to);

            return [
                'representative_id' => $rep->id, 'name' => $rep->name, 'is_active' => $rep->is_active,
                'collected' => $a['collected']['total'], 'handed_over' => $a['handed_over'],
                'commission_earned' => $a['commission']['earned'], 'commission_due' => $a['commission']['due'],
                'balance' => $a['balance'], 'stock_held' => $a['stock_held'],
            ];
        });

        return ['from' => $from, 'to' => $to, 'representatives' => $rows->all(), 'total_balance' => (int) $rows->sum('balance')];
    }
}
