<?php

namespace Tests\Feature\Api\V1;

use App\Models\Business;
use App\Models\Product;
use App\Models\StockItem;
use App\Models\User;
use App\Services\StockService;
use App\Support\Access\RoleTemplates;
use App\Support\Features;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesBusinesses;
use Tests\TestCase;

class AccountingTest extends TestCase
{
    use CreatesBusinesses, RefreshDatabase;

    private Business $a;

    private Business $b;

    private User $adminA;

    private User $adminB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = $this->business('Alpha Suits');
        $this->b = $this->business('Beta Suits');
        $this->adminA = $this->userWithRole($this->a, RoleTemplates::BUSINESS_ADMIN);
        $this->adminB = $this->userWithRole($this->b, RoleTemplates::BUSINESS_ADMIN);
    }

    /**
     * @return list<StockItem>
     */
    private function stock(int $count): array
    {
        return app(TenantContext::class)->runAs($this->a, function () use ($count): array {
            $product = Product::query()->create(['name' => 'Two piece', 'selling_price' => 10000]);

            return collect(range(1, $count))
                ->map(fn () => app(StockService::class)->receive($product, 6000, 10000, [], 'purchase', null, null))
                ->all();
        });
    }

    /**
     * A representative with 4 suits out, 3 sold (one on credit) and one returned.
     *
     * @return array{rep: int, customer: int, login: User}
     */
    private function trade(?int $ruleId = null): array
    {
        $items = $this->stock(4);
        $this->as($this->adminA);
        $login = $this->userWithRole($this->a, RoleTemplates::REPRESENTATIVE);
        $rep = $this->postJson('/api/v1/representatives', [
            'name' => 'Ali', 'user_id' => $login->id, 'opening_balance' => 1000, 'commission_rule_id' => $ruleId,
        ])->assertCreated()->json('data.id');
        $customer = $this->postJson('/api/v1/customers', ['name' => 'Bashir', 'representative_id' => $rep])->json('data.id');
        $this->postJson('/api/v1/distributions', [
            'representative_id' => $rep, 'type' => 'issue', 'distributed_on' => '2026-12-01', 'barcodes' => array_map(fn ($i) => $i->barcode, $items),
        ])->assertCreated();

        // two cash sales (20000), one credit sale of 10000 with 1000 paid
        $this->postJson('/api/v1/sales', ['customer_id' => $customer, 'representative_id' => $rep, 'sold_on' => '2026-12-02', 'payment_type' => 'cash', 'barcodes' => [$items[0]->barcode, $items[1]->barcode]])->assertCreated();
        $sale = $this->postJson('/api/v1/sales', ['customer_id' => $customer, 'representative_id' => $rep, 'sold_on' => '2026-12-03', 'payment_type' => 'credit', 'paid' => 1000, 'barcodes' => [$items[2]->barcode]])->assertCreated()->json('data');
        $this->postJson('/api/v1/recoveries', ['customer_id' => $customer, 'amount' => 4000, 'received_on' => '2026-12-04'])->assertCreated();
        // the credit sale comes back, 1000 refunded in cash
        $this->postJson("/api/v1/sales/{$sale['id']}/returns", ['returned_on' => '2026-12-05', 'sale_item_ids' => [$sale['items'][0]['id']], 'refund_amount' => 1000])->assertCreated();

        return ['rep' => $rep, 'customer' => $customer, 'login' => $login];
    }

    private function rule(string $type, int $value, string $basis = 'on_sale'): int
    {
        $this->as($this->adminA);

        return $this->postJson('/api/v1/commission-rules', ['name' => 'Rule', 'type' => $type, 'value' => $value, 'basis' => $basis])
            ->assertCreated()->json('data.id');
    }

    public function test_account_without_a_commission_rule(): void
    {
        $t = $this->trade();
        $this->as($this->adminA);

        // collected: 20000 + 1000 + 4000 - 1000 refund = 24000; opening 1000
        $this->getJson("/api/v1/representatives/{$t['rep']}/account")->assertOk()
            ->assertJsonPath('data.collected.total', 24000)->assertJsonPath('data.balance', 25000)
            ->assertJsonPath('data.commission.earned', 0)->assertJsonPath('data.stock_held.count', 2)->assertJsonPath('data.stock_held.value', 20000);

        $this->getJson("/api/v1/representatives/{$t['rep']}/account?from=2026-12-04&to=2026-12-05")->assertOk()
            ->assertJsonPath('data.opening_balance', 0)->assertJsonPath('data.collected.total', 3000);
    }

    public function test_percent_commission_on_sale_and_on_collection(): void
    {
        $sale = $this->rule('percent', 1000);
        $t = $this->trade($sale);
        $this->as($this->adminA);
        // sales 30000 - returned 10000 = 20000 -> 10%
        $this->getJson("/api/v1/representatives/{$t['rep']}/account")->assertJsonPath('data.commission.earned', 2000);

        $collection = $this->rule('percent', 500, 'on_collection');
        $this->putJson("/api/v1/representatives/{$t['rep']}", ['commission_rule_id' => $collection])->assertOk();
        // paid 21000 + recovered 4000 - refund 1000 = 24000 -> 5%
        $this->getJson("/api/v1/representatives/{$t['rep']}/account")->assertJsonPath('data.commission.earned', 1200);
    }

    public function test_fixed_commission_per_suit_and_switching_the_option_off(): void
    {
        $rule = $this->rule('fixed_per_suit', 300);
        $t = $this->trade($rule);
        $this->as($this->adminA);
        // 3 sold - 1 returned
        $this->getJson("/api/v1/representatives/{$t['rep']}/account")->assertJsonPath('data.commission.earned', 600);

        $this->feature($this->a, Features::COMMISSION, false);
        $this->as($this->adminA);
        $this->getJson("/api/v1/representatives/{$t['rep']}/account")->assertJsonPath('data.commission.earned', 0)->assertJsonPath('data.commission.rule', null);
        $this->getJson('/api/v1/commission-rules')->assertForbidden();
    }

    public function test_settlement_lowers_the_balance_and_commission_due(): void
    {
        $rule = $this->rule('percent', 1000);
        $t = $this->trade($rule);
        $this->as($this->adminA);

        $this->postJson('/api/v1/settlements', ['representative_id' => $t['rep'], 'settled_on' => '2026-12-06'])
            ->assertUnprocessable()->assertJsonValidationErrors('cash_received');
        $id = $this->postJson('/api/v1/settlements', ['representative_id' => $t['rep'], 'settled_on' => '2026-12-06', 'cash_received' => 20000, 'commission_paid' => 1500])
            ->assertCreated()->assertJsonPath('data.cash_received', 20000)->json('data.id');

        $this->getJson("/api/v1/representatives/{$t['rep']}/account")
            ->assertJsonPath('data.handed_over', 20000)->assertJsonPath('data.commission.due', 500)
            ->assertJsonPath('data.balance', 25000 - 20000 - 1500);
        $this->getJson('/api/v1/settlements')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/settlements/$id")->assertOk();

        $this->as($this->adminB);
        $this->getJson("/api/v1/settlements/$id")->assertNotFound();
        $this->getJson("/api/v1/representatives/{$t['rep']}/account")->assertNotFound();
        $this->postJson('/api/v1/settlements', ['representative_id' => $t['rep'], 'settled_on' => '2026-12-06', 'cash_received' => 5])->assertUnprocessable();

        $this->feature($this->a, Features::SETTLEMENTS, false);
        $this->as($this->adminA);
        $this->getJson('/api/v1/settlements')->assertForbidden();
    }

    public function test_a_representative_sees_only_their_own_account(): void
    {
        $t = $this->trade();
        $this->as($this->adminA);
        $other = $this->postJson('/api/v1/representatives', ['name' => 'Omar'])->json('data.id');
        $this->postJson('/api/v1/settlements', ['representative_id' => $t['rep'], 'settled_on' => '2026-12-06', 'cash_received' => 100]);
        $this->postJson('/api/v1/settlements', ['representative_id' => $other, 'settled_on' => '2026-12-06', 'cash_received' => 200]);

        $this->as($t['login']);
        $this->getJson("/api/v1/representatives/{$t['rep']}/account")->assertOk();
        $this->getJson("/api/v1/representatives/$other/account")->assertNotFound();
        $this->getJson('/api/v1/settlements')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson('/api/v1/settlements', ['representative_id' => $t['rep'], 'settled_on' => '2026-12-06', 'cash_received' => 5])->assertForbidden();
        $this->getJson('/api/v1/reports/profit-loss')->assertForbidden();
    }

    public function test_expenses_crud_filters_and_tenancy(): void
    {
        $this->as($this->adminA);
        $id = $this->postJson('/api/v1/expenses', ['expense_date' => '2026-12-02', 'category' => 'Rent', 'amount' => 5000])->assertCreated()
            ->assertJsonPath('data.expense_date', '2026-12-02')->json('data.id');
        $this->postJson('/api/v1/expenses', ['expense_date' => '2026-12-09', 'category' => 'Fuel', 'amount' => 700, 'description' => 'Trip'])->assertCreated();
        $this->putJson("/api/v1/expenses/$id", ['amount' => 5500])->assertOk()->assertJsonPath('data.amount', 5500);

        $this->getJson('/api/v1/expenses')->assertOk()->assertJsonPath('data.0.category', 'Fuel');
        $this->getJson('/api/v1/expenses?category=Rent')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/expenses?from=2026-12-05')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/expenses?q=Trip')->assertJsonCount(1, 'data');
        $this->postJson('/api/v1/expenses', ['category' => 'x'])->assertUnprocessable();

        $this->as($this->adminB);
        $this->getJson("/api/v1/expenses/$id")->assertNotFound();
        $this->getJson('/api/v1/expenses')->assertJsonCount(0, 'data');
        $this->as($this->adminA);
        $this->feature($this->a, Features::EXPENSES, false);
        $this->as($this->adminA);
        $this->getJson('/api/v1/expenses')->assertForbidden();
    }

    public function test_commission_rules_are_validated_and_tenant_scoped(): void
    {
        $id = $this->rule('percent', 1000);
        $this->postJson('/api/v1/commission-rules', ['name' => 'Bad', 'type' => 'weird', 'value' => 1, 'basis' => 'on_sale'])->assertUnprocessable();
        $this->putJson("/api/v1/commission-rules/$id", ['name' => 'Renamed'])->assertOk()->assertJsonPath('data.name', 'Renamed');

        $this->as($this->adminB);
        $this->getJson("/api/v1/commission-rules/$id")->assertNotFound();
        $this->postJson('/api/v1/representatives', ['name' => 'X', 'commission_rule_id' => $id])->assertUnprocessable()->assertJsonValidationErrors('commission_rule_id');
    }

    public function test_profit_and_loss(): void
    {
        $rule = $this->rule('percent', 1000);
        $this->trade($rule);
        $this->as($this->adminA);
        $this->postJson('/api/v1/expenses', ['expense_date' => '2026-12-02', 'category' => 'Rent', 'amount' => 1500]);
        $writeOff = $this->stock(1)[0];
        $this->postJson('/api/v1/stock-items/write-off', ['ids' => [$writeOff->id], 'reason' => 'Torn'])->assertOk();

        // sales 30000 - returns 10000 = 20000; cost 3 x 6000 - 1 x 6000 = 12000; gross 8000
        // commission 2000, write-off 6000, expenses 1500 -> net -1500
        $this->getJson('/api/v1/reports/profit-loss')->assertOk()
            ->assertJsonPath('data.net_sales', 20000)->assertJsonPath('data.cost_of_goods', 12000)->assertJsonPath('data.gross_profit', 8000)
            ->assertJsonPath('data.commission', 2000)->assertJsonPath('data.write_offs', 6000)->assertJsonPath('data.expenses', 1500)
            ->assertJsonPath('data.net_profit', -1500)->assertJsonPath('data.expenses_by_category.0.category', 'Rent');

        $this->getJson('/api/v1/reports/profit-loss?from=2026-12-03&to=2026-12-03')->assertOk()->assertJsonPath('data.sales', 10000)->assertJsonPath('data.expenses', 0);
        $this->getJson('/api/v1/reports/profit-loss?from=2026-12-05&to=2026-12-01')->assertUnprocessable();

        $this->feature($this->a, Features::EXPENSES, false);
        $this->feature($this->a, Features::COMMISSION, false);
        $this->as($this->adminA);
        $this->getJson('/api/v1/reports/profit-loss')->assertOk()->assertJsonPath('data.expenses', null)->assertJsonPath('data.commission', null)
            ->assertJsonPath('data.net_profit', 2000);

        $this->feature($this->a, Features::PROFIT_REPORTS, false);
        $this->as($this->adminA);
        $this->getJson('/api/v1/reports/profit-loss')->assertForbidden();

        $this->as($this->adminB);
        $this->getJson('/api/v1/reports/profit-loss')->assertOk()->assertJsonPath('data.sales', 0);
    }
}
