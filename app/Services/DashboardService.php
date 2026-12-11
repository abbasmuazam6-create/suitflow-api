<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Expense;
use App\Models\ProductionBatch;
use App\Models\Purchase;
use App\Models\Recovery;
use App\Models\Representative;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockItem;
use App\Models\User;
use App\Support\Access\Permissions;
use App\Support\Features;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * The home screen numbers. A section appears only when the person may see it
 * and the business has the option on; a representative sees only their own.
 */
class DashboardService
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly AccessScope $scope,
        private readonly CustomerAccountService $accounts,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function summary(User $user): array
    {
        $today = now()->toDateString();
        $monthStart = now()->startOfMonth()->toDateString();
        $data = [];

        if ($user->can(Permissions::SALES_VIEW_ALL) || $user->can(Permissions::SALES_VIEW_OWN)) {
            $own = $this->scope->representativeId($user, Permissions::SALES_VIEW_ALL);
            $sales = fn () => Sale::query()->when($own !== null, fn ($q) => $q->where('representative_id', $own));
            $data['sales'] = [
                'today' => ['count' => $sales()->whereDate('sold_on', $today)->count(), 'total' => (int) $sales()->whereDate('sold_on', $today)->sum('total')],
                'month' => ['count' => $sales()->whereDate('sold_on', '>=', $monthStart)->count(), 'total' => (int) $sales()->whereDate('sold_on', '>=', $monthStart)->sum('total')],
            ];
            $data['sales']['week'] = $this->week($sales);
            $data['sales']['payment_split'] = [
                'cash' => (int) $sales()->whereDate('sold_on', '>=', $monthStart)->where('payment_type', Sale::CASH)->sum('total'),
                'credit' => (int) $sales()->whereDate('sold_on', '>=', $monthStart)->where('payment_type', Sale::CREDIT)->sum('total'),
            ];
            $data['sales']['top_products'] = SaleItem::query()
                ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                ->join('stock_items', 'stock_items.id', '=', 'sale_items.stock_item_id')
                ->join('products', 'products.id', '=', 'stock_items.product_id')
                ->where('sale_items.returned', false)
                ->whereDate('sales.sold_on', '>=', $monthStart)
                ->when($own !== null, fn ($q) => $q->where('sales.representative_id', $own))
                ->groupBy('products.id', 'products.name')
                ->selectRaw('products.id as product_id, products.name as name, COUNT(*) as suits, SUM(sale_items.price) as revenue')
                ->orderByDesc('suits')->orderBy('products.id')->limit(5)->get()
                ->map(fn ($row) => ['product_id' => (int) $row->product_id, 'name' => $row->name, 'suits' => (int) $row->suits, 'revenue' => (int) $row->revenue])->all();
            $data['sales']['recent'] = $sales()->with('customer')->orderByDesc('sold_on')->orderByDesc('id')->limit(5)->get()
                ->map(fn (Sale $sale) => ['id' => $sale->id, 'customer' => $sale->customer?->name, 'total' => $sale->total, 'sold_on' => $sale->sold_on->toDateString()])->all();
        }

        if ($user->can(Permissions::INVENTORY_VIEW)) {
            $own = $this->scope->representativeId($user, Permissions::INVENTORY_MANAGE, Permissions::SALES_VIEW_ALL);
            $stock = StockItem::query()->when($own !== null, fn ($q) => $q->where('representative_id', $own)->where('status', StockItem::WITH_REPRESENTATIVE));
            $data['stock'] = (clone $stock)->selectRaw('status, COUNT(*) as items')->groupBy('status')->pluck('items', 'status')
                ->map(fn ($n) => (int) $n)->all();

            if ($own === null) {
                $data['stock_value'] = StockItem::query()->whereIn('status', [StockItem::IN_WAREHOUSE, StockItem::WITH_REPRESENTATIVE])
                    ->selectRaw('status, SUM(selling_price) as value')->groupBy('status')->pluck('value', 'status')
                    ->map(fn ($v) => (int) $v)->all();
            }
        }

        if ($user->can(Permissions::ACCOUNTS_VIEW)) {
            $balances = $this->accounts->balances(Customer::query()->pluck('id')->map(fn ($id) => (int) $id)->all());
            $data['receivable'] = [
                'total' => array_sum(array_filter($balances, fn (int $b) => $b > 0)),
                'customers_owing' => count(array_filter($balances, fn (int $b) => $b > 0)),
                'top' => $this->topDebtors($balances),
            ];
        }

        if ($user->can(Permissions::RECOVERIES_VIEW_ALL)) {
            $data['recoveries'] = [
                'month' => (int) Recovery::query()->whereDate('received_on', '>=', $monthStart)->sum('amount'),
            ];
        }

        if ($user->can(Permissions::EXPENSES_VIEW) && $this->tenant->featureEnabled(Features::EXPENSES)) {
            $data['expenses'] = ['month' => (int) Expense::query()->whereDate('expense_date', '>=', $monthStart)->sum('amount')];
        }

        if ($user->can(Permissions::CUSTOMERS_VIEW)) {
            $own = $this->scope->representativeId($user, Permissions::SALES_VIEW_ALL);
            $data['customers'] = ['total' => Customer::query()->when($own !== null, fn ($q) => $q->where('representative_id', $own))->count()];
        }

        if ($user->can(Permissions::REPRESENTATIVES_VIEW) && $this->scope->representativeId($user, Permissions::SALES_VIEW_ALL) === null) {
            $data['representatives'] = [
                'active' => Representative::query()->where('is_active', true)->count(),
                'top' => Sale::query()
                    ->join('representatives', 'representatives.id', '=', 'sales.representative_id')
                    ->whereDate('sales.sold_on', '>=', $monthStart)
                    ->groupBy('representatives.id', 'representatives.name')
                    ->selectRaw('representatives.id as id, representatives.name as name, COUNT(*) as sales, SUM(sales.total) as total')
                    ->orderByDesc('total')->orderBy('representatives.id')->limit(5)->get()
                    ->map(fn ($row) => ['id' => (int) $row->id, 'name' => $row->name, 'sales' => (int) $row->sales, 'total' => (int) $row->total])->all(),
            ];
        }

        if ($user->can(Permissions::PURCHASES_VIEW)) {
            $data['purchases'] = [
                'month' => (int) Purchase::query()->whereDate('purchased_on', '>=', $monthStart)->sum('total'),
                'unpaid' => (int) Purchase::query()->selectRaw('COALESCE(SUM(total - paid), 0) as due')->value('due'),
            ];
        }

        if ($user->can(Permissions::PRODUCTION_VIEW) && $this->tenant->featureEnabled(Features::MANUFACTURING)) {
            $open = ProductionBatch::query()->where('status', ProductionBatch::OPEN);
            $done = ProductionBatch::query()->where('status', ProductionBatch::COMPLETED);
            $data['production'] = [
                'open_batches' => (clone $open)->count(),
                'planned_suits' => (int) (clone $open)->sum('planned_quantity'),
                // Finished suits made by completed batches.
                'finished_total' => (int) (clone $done)->sum('good_quantity'),
                'finished_month' => (int) (clone $done)->whereDate('completed_on', '>=', $monthStart)->sum('good_quantity'),
            ];
        }

        return $data;
    }

    /**
     * Sales for each of the last seven days, oldest first, zeros included.
     *
     * @param  callable(): Builder<Sale>  $sales
     * @return list<array{date: string, count: int, total: int}>
     */
    private function week(callable $sales): array
    {
        $start = now()->subDays(6)->startOfDay();
        $rows = $sales()->whereDate('sold_on', '>=', $start->toDateString())
            ->selectRaw('sold_on, COUNT(*) as sales_count, SUM(total) as sales_total')->groupBy('sold_on')->get()
            ->keyBy(fn ($row) => Carbon::parse($row->getRawOriginal('sold_on'))->toDateString());

        $days = [];

        for ($i = 0; $i < 7; $i++) {
            $date = $start->copy()->addDays($i)->toDateString();
            $days[] = ['date' => $date, 'count' => (int) ($rows[$date]->sales_count ?? 0), 'total' => (int) ($rows[$date]->sales_total ?? 0)];
        }

        return $days;
    }

    /**
     * @param  array<int, int>  $balances
     * @return list<array{id: int, name: string, balance: int}>
     */
    private function topDebtors(array $balances): array
    {
        arsort($balances);
        $ids = array_keys(array_filter(array_slice($balances, 0, 5, true), fn (int $b) => $b > 0));

        if ($ids === []) {
            return [];
        }

        $names = Customer::query()->whereIn('id', $ids)->pluck('name', 'id');

        return array_map(fn (int $id) => ['id' => $id, 'name' => (string) $names[$id], 'balance' => $balances[$id]], $ids);
    }
}
