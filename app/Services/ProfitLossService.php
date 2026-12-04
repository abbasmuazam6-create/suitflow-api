<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Representative;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Support\Features;
use App\Support\Tenancy\TenantContext;

/**
 * Profit and loss for a period. Sections that belong to an option the
 * business has switched off are left out (null) and not counted.
 */
class ProfitLossService
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly RepresentativeAccountService $accounts,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function report(?string $from, ?string $to): array
    {
        $between = fn (string $column) => fn ($q) => $q
            ->when($from, fn ($q2, $v) => $q2->whereDate($column, '>=', $v))
            ->when($to, fn ($q2, $v) => $q2->whereDate($column, '<=', $v));

        $revenue = (int) Sale::query()->tap($between('sold_on'))->sum('total');
        $returns = (int) SaleReturn::query()->tap($between('returned_on'))->sum('credit_amount');
        $soldCost = (int) SaleItem::query()
            ->whereIn('sale_id', Sale::query()->tap($between('sold_on'))->select('id'))->sum('cost_price');
        $returnedCost = (int) SaleItem::query()
            ->whereIn('id', SaleReturnItem::query()
                ->whereIn('sale_return_id', SaleReturn::query()->tap($between('returned_on'))->select('id'))->select('sale_item_id'))
            ->sum('cost_price');

        $netSales = $revenue - $returns;
        $cogs = $soldCost - $returnedCost;
        $gross = $netSales - $cogs;

        $writeOffs = (int) StockItem::query()
            ->whereIn('id', StockMovement::query()->where('type', 'written_off')->tap($between('created_at'))->select('stock_item_id'))
            ->sum('cost_price');

        $commission = null;

        if ($this->tenant->featureEnabled(Features::COMMISSION)) {
            $commission = 0;

            foreach (Representative::query()->whereNotNull('commission_rule_id')->get() as $rep) {
                $commission += $this->accounts->commission($rep, $from, $to)['earned'];
            }
        }

        $expenses = null;
        $byCategory = null;

        if ($this->tenant->featureEnabled(Features::EXPENSES)) {
            $rows = Expense::query()->tap($between('expense_date'))->selectRaw('category, SUM(amount) as total')
                ->groupBy('category')->orderBy('category')->get();
            $byCategory = $rows->map(fn ($r) => ['category' => $r->category, 'amount' => (int) $r->total])->all();
            $expenses = (int) $rows->sum('total');
        }

        return [
            'from' => $from,
            'to' => $to,
            'sales' => $revenue,
            'returns' => $returns,
            'net_sales' => $netSales,
            'cost_of_goods' => $cogs,
            'gross_profit' => $gross,
            'commission' => $commission,
            'write_offs' => $writeOffs,
            'expenses' => $expenses,
            'expenses_by_category' => $byCategory,
            'net_profit' => $gross - ($commission ?? 0) - $writeOffs - ($expenses ?? 0),
        ];
    }
}
