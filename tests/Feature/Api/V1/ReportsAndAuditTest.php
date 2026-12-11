<?php

namespace Tests\Feature\Api\V1;

use App\Models\AuditLog;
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

class ReportsAndAuditTest extends TestCase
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
     * Two suits sold (one on credit) and one left in the warehouse.
     *
     * @return array{customer: int, rep: int, login: User}
     */
    private function trade(): array
    {
        $items = $this->stock(3);
        $this->as($this->adminA);
        $login = $this->userWithRole($this->a, RoleTemplates::REPRESENTATIVE);
        $rep = $this->postJson('/api/v1/representatives', ['name' => 'Ali', 'user_id' => $login->id])->json('data.id');
        $customer = $this->postJson('/api/v1/customers', ['name' => 'Bashir', 'representative_id' => $rep])->json('data.id');
        $this->postJson('/api/v1/distributions', ['representative_id' => $rep, 'type' => 'issue', 'distributed_on' => today()->toDateString(), 'barcodes' => [$items[0]->barcode, $items[1]->barcode]])->assertCreated();
        $today = today()->toDateString();
        $this->postJson('/api/v1/sales', ['customer_id' => $customer, 'representative_id' => $rep, 'sold_on' => $today, 'payment_type' => 'cash', 'barcodes' => [$items[0]->barcode]])->assertCreated();
        $this->postJson('/api/v1/sales', ['customer_id' => $customer, 'representative_id' => $rep, 'sold_on' => $today, 'payment_type' => 'credit', 'paid' => 4000, 'barcodes' => [$items[1]->barcode]])->assertCreated();

        return ['customer' => $customer, 'rep' => $rep, 'login' => $login];
    }

    public function test_dashboard_shows_only_what_the_person_may_see(): void
    {
        $t = $this->trade();

        $this->as($this->adminA);
        $this->getJson('/api/v1/dashboard')->assertOk()
            ->assertJsonPath('data.sales.today.count', 2)->assertJsonPath('data.sales.today.total', 20000)
            ->assertJsonPath('data.stock.sold', 2)->assertJsonPath('data.stock.in_warehouse', 1)
            ->assertJsonPath('data.receivable.total', 6000)->assertJsonPath('data.receivable.customers_owing', 1)
            ->assertJsonPath('data.expenses.month', 0)
            ->assertJsonCount(7, 'data.sales.week')->assertJsonPath('data.sales.week.6.total', 20000)
            ->assertJsonPath('data.sales.payment_split.cash', 10000)->assertJsonPath('data.sales.payment_split.credit', 10000)
            ->assertJsonPath('data.sales.top_products.0.suits', 2)->assertJsonCount(2, 'data.sales.recent')
            ->assertJsonPath('data.receivable.top.0.balance', 6000)->assertJsonPath('data.representatives.active', 1)
            ->assertJsonPath('data.stock_value.in_warehouse', 10000)->assertJsonPath('data.customers.total', 1)
            ->assertJsonPath('data.production.finished_month', 0)->assertJsonPath('data.production.finished_total', 0);

        $this->as($t['login']);
        $data = $this->getJson('/api/v1/dashboard')->assertOk()->assertJsonPath('data.sales.month.count', 2)->json('data');
        $this->assertArrayNotHasKey('receivable', $data);
        $this->assertArrayNotHasKey('expenses', $data);
        $this->assertArrayNotHasKey('representatives', $data);
        $this->assertArrayNotHasKey('stock_value', $data);
        $this->assertArrayNotHasKey('in_warehouse', $data['stock']);

        $this->as($this->adminB);
        $this->getJson('/api/v1/dashboard')->assertOk()->assertJsonPath('data.sales.month.count', 0)->assertJsonPath('data.receivable.total', 0);
    }

    public function test_reports(): void
    {
        $t = $this->trade();
        $this->as($this->adminA);

        $this->getJson('/api/v1/reports/sales')->assertOk()
            ->assertJsonPath('data.totals.total', 20000)->assertJsonPath('data.totals.sales', 2)->assertJsonCount(1, 'data.by_day')
            ->assertJsonPath('data.by_representative.0.name', 'Ali')->assertJsonPath('data.by_product.0.suits', 2);
        $this->getJson('/api/v1/reports/sales?from='.today()->addDay()->toDateString())->assertOk()->assertJsonPath('data.totals.sales', 0);
        $this->getJson('/api/v1/reports/stock')->assertOk()->assertJsonPath('data.totals.sold.items', 2)->assertJsonPath('data.totals.in_warehouse.value', 10000);
        $this->getJson('/api/v1/reports/receivables')->assertOk()->assertJsonPath('data.total', 6000)->assertJsonPath('data.customers.0.name', 'Bashir');
        $this->getJson('/api/v1/reports/receivables?representative_id=999')->assertOk()->assertJsonPath('data.total', 0);
        $this->getJson('/api/v1/reports/representatives')->assertOk()->assertJsonPath('data.representatives.0.collected', 14000);

        $this->as($t['login']);
        $this->getJson('/api/v1/reports/sales')->assertForbidden();

        $this->as($this->adminB);
        $this->getJson('/api/v1/reports/sales')->assertOk()->assertJsonPath('data.totals.sales', 0);
        $this->getJson('/api/v1/reports/receivables')->assertOk()->assertJsonCount(0, 'data.customers');

        $this->feature($this->a, Features::REPORTS, false);
        $this->as($this->adminA);
        $this->getJson('/api/v1/reports/stock')->assertForbidden();
    }

    public function test_audit_log_records_changes_and_can_be_switched_off(): void
    {
        $this->as($this->adminA);
        $id = $this->postJson('/api/v1/customers', ['name' => 'Bashir', 'phone' => '0301'])->json('data.id');
        $this->putJson("/api/v1/customers/$id", ['name' => 'Bashir Ahmed'])->assertOk();

        $log = $this->getJson('/api/v1/audit-logs')->assertOk()->assertJsonCount(2, 'data')->json('data');
        $this->assertSame('customer.updated', $log[0]['event']);
        $this->assertSame(['from' => 'Bashir', 'to' => 'Bashir Ahmed'], $log[0]['meta']['name']);
        $this->assertSame($this->adminA->id, $log[0]['user_id']);
        $this->assertSame($this->adminA->name, $log[0]['user']);
        $this->getJson('/api/v1/audit-logs?event=customer.created')->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/audit-logs?subject_type=customer&subject_id=$id")->assertJsonCount(2, 'data');

        $this->as($this->adminB);
        $this->getJson('/api/v1/audit-logs')->assertOk()->assertJsonCount(0, 'data');

        $this->as($this->userWithRole($this->a, RoleTemplates::WAREHOUSE));
        $this->getJson('/api/v1/audit-logs')->assertForbidden();

        $this->feature($this->a, Features::AUDIT_LOG, false);
        $this->as($this->adminA);
        $this->postJson('/api/v1/customers', ['name' => 'Not logged'])->assertCreated();
        $this->getJson('/api/v1/audit-logs')->assertForbidden();
        $this->assertSame(2, AuditLog::query()->withoutGlobalScopes()->count());
    }
}
