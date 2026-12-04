<?php

namespace App\Services;

use App\Models\CommissionRule;
use App\Models\Recovery;
use App\Models\Representative;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\Settlement;
use App\Models\StockItem;
use App\Support\Features;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;

/**
 * What a representative owes the business and what commission they have earned.
 *
 * Balance (positive = the representative owes the business) =
 *   opening balance + cash collected - cash handed over - commission paid.
 * Cash collected = paid at sale + recoveries - refunds given out.
 * Commission is worked out from the representative's rule; with no rule, or the
 * commission option off, it is zero.
 */
class RepresentativeAccountService
{
    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * @return array<string, mixed>
     */
    public function account(Representative $rep, ?string $from = null, ?string $to = null): array
    {
        $id = $rep->getKey();
        $range = fn (string $column) => fn (Builder $q) => $q
            ->when($from, fn (Builder $q2, $v) => $q2->whereDate($column, '>=', $v))
            ->when($to, fn (Builder $q2, $v) => $q2->whereDate($column, '<=', $v));

        $paidAtSale = (int) Sale::query()->where('representative_id', $id)->tap($range('sold_on'))->sum('paid');
        $recovered = (int) Recovery::query()->where('representative_id', $id)->tap($range('received_on'))->sum('amount');
        $refunds = (int) SaleReturn::query()->where('representative_id', $id)->tap($range('returned_on'))->sum('refund_amount');
        $handed = (int) Settlement::query()->where('representative_id', $id)->tap($range('settled_on'))->sum('cash_received');
        $commissionPaid = (int) Settlement::query()->where('representative_id', $id)->tap($range('settled_on'))->sum('commission_paid');
        $collected = $paidAtSale + $recovered - $refunds;
        $opening = $from === null ? $rep->opening_balance : 0;

        $held = StockItem::query()->where('status', StockItem::WITH_REPRESENTATIVE)->where('representative_id', $id);
        $commission = $this->commission($rep, $from, $to);

        return [
            'representative' => ['id' => $rep->id, 'name' => $rep->name],
            'from' => $from,
            'to' => $to,
            'opening_balance' => $opening,
            'collected' => ['paid_at_sale' => $paidAtSale, 'recoveries' => $recovered, 'refunds' => $refunds, 'total' => $collected],
            'handed_over' => $handed,
            'commission' => $commission + ['paid' => $commissionPaid, 'due' => $commission['earned'] - $commissionPaid],
            'balance' => $opening + $collected - $handed - $commissionPaid,
            'stock_held' => ['count' => (clone $held)->count(), 'value' => (int) (clone $held)->sum('selling_price')],
        ];
    }

    /**
     * Commission earned in a period.
     *
     * @return array{rule: ?array<string, mixed>, earned: int}
     */
    public function commission(Representative $rep, ?string $from, ?string $to): array
    {
        $rule = $rep->commission_rule_id === null || ! $this->tenant->featureEnabled(Features::COMMISSION)
            ? null
            : CommissionRule::query()->where('is_active', true)->find($rep->commission_rule_id);

        if ($rule === null) {
            return ['rule' => null, 'earned' => 0];
        }

        $id = $rep->getKey();
        $range = fn (string $column) => fn (Builder $q) => $q
            ->when($from, fn (Builder $q2, $v) => $q2->whereDate($column, '>=', $v))
            ->when($to, fn (Builder $q2, $v) => $q2->whereDate($column, '<=', $v));

        if ($rule->type === CommissionRule::FIXED_PER_SUIT) {
            $sold = SaleItem::query()
                ->whereIn('sale_id', Sale::query()->where('representative_id', $id)->tap($range('sold_on'))->select('id'))->count();
            $returned = SaleReturnItem::query()
                ->whereIn('sale_return_id', SaleReturn::query()->where('representative_id', $id)->tap($range('returned_on'))->select('id'))->count();
            $earned = max(0, $sold - $returned) * $rule->value;
        } else {
            $sales = Sale::query()->where('representative_id', $id)->tap($range('sold_on'));
            $returns = SaleReturn::query()->where('representative_id', $id)->tap($range('returned_on'));

            $base = $rule->basis === CommissionRule::ON_SALE
                ? (int) (clone $sales)->sum('total') - (int) (clone $returns)->sum('credit_amount')
                : (int) (clone $sales)->sum('paid')
                    + (int) Recovery::query()->where('representative_id', $id)->tap($range('received_on'))->sum('amount')
                    - (int) (clone $returns)->sum('refund_amount');
            $earned = intdiv(max(0, $base) * $rule->value, 10000);
        }

        return [
            'rule' => ['id' => $rule->id, 'name' => $rule->name, 'type' => $rule->type, 'value' => $rule->value, 'basis' => $rule->basis],
            'earned' => $earned,
        ];
    }
}
