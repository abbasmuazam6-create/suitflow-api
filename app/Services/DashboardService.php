<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Expense;
use App\Models\Recovery;
use App\Models\Sale;
use App\Models\StockItem;
use App\Models\User;
use App\Support\Access\Permissions;
use App\Support\Features;
use App\Support\Tenancy\TenantContext;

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
        }

        if ($user->can(Permissions::INVENTORY_VIEW)) {
            $own = $this->scope->representativeId($user, Permissions::INVENTORY_MANAGE, Permissions::SALES_VIEW_ALL);
            $stock = StockItem::query()->when($own !== null, fn ($q) => $q->where('representative_id', $own)->where('status', StockItem::WITH_REPRESENTATIVE));
            $data['stock'] = (clone $stock)->selectRaw('status, COUNT(*) as items')->groupBy('status')->pluck('items', 'status')
                ->map(fn ($n) => (int) $n)->all();
        }

        if ($user->can(Permissions::ACCOUNTS_VIEW)) {
            $balances = $this->accounts->balances(Customer::query()->pluck('id')->map(fn ($id) => (int) $id)->all());
            $data['receivable'] = [
                'total' => array_sum(array_filter($balances, fn (int $b) => $b > 0)),
                'customers_owing' => count(array_filter($balances, fn (int $b) => $b > 0)),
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

        return $data;
    }
}
