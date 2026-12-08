<?php

namespace Tests\Feature\Api\V1;

use App\Models\Business;
use App\Models\StockItem;
use App\Models\User;
use App\Support\Access\RoleTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesBusinesses;
use Tests\TestCase;

class ReversalTest extends TestCase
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
     * @return array{supplier: int, product: int}
     */
    private function setup1(): array
    {
        return [
            'supplier' => $this->postJson('/api/v1/suppliers', ['name' => 'Noor Textiles'])->assertCreated()->json('data.id'),
            'product' => $this->postJson('/api/v1/products', ['name' => 'Two piece', 'cost_price' => 6000, 'selling_price' => 9000])->assertCreated()->json('data.id'),
        ];
    }

    private function buy(array $m, int $quantity = 2, int $paid = 12000): int
    {
        return $this->postJson('/api/v1/purchases', [
            'supplier_id' => $m['supplier'], 'kind' => 'finished', 'purchased_on' => '2026-12-01', 'paid' => $paid,
            'items' => [['product_id' => $m['product'], 'quantity' => $quantity, 'unit_cost' => 6000]],
        ])->assertCreated()->json('data.id');
    }

    /**
     * @return list<int>
     */
    private function suitIds(): array
    {
        return StockItem::query()->orderBy('id')->pluck('id')->all();
    }

    public function test_deleting_a_purchase_removes_its_suits_and_payment(): void
    {
        $this->as($this->adminA);
        $m = $this->setup1();
        $id = $this->buy($m, 2, 5000);

        $this->getJson("/api/v1/purchases/$id/impact")->assertOk()
            ->assertJsonPath('data.can_delete', true)
            ->assertJsonPath('data.blockers', []);
        $this->assertNotEmpty($this->getJson("/api/v1/purchases/$id/impact")->json('data.effects'));
        $this->getJson("/api/v1/suppliers/{$m['supplier']}/ledger")->assertJsonPath('data.balance', 7000);

        $this->deleteJson("/api/v1/purchases/$id")->assertOk()->assertJsonStructure(['effects']);

        $this->getJson("/api/v1/purchases/$id")->assertNotFound();
        $this->getJson('/api/v1/stock-items')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/suppliers/{$m['supplier']}/ledger")->assertJsonPath('data.balance', 0);
    }

    public function test_a_purchase_cannot_be_deleted_once_its_suits_have_left_the_warehouse(): void
    {
        $this->as($this->adminA);
        $m = $this->setup1();
        $id = $this->buy($m);
        $rep = $this->postJson('/api/v1/representatives', ['name' => 'Ali'])->json('data.id');
        $this->postJson('/api/v1/distributions', [
            'representative_id' => $rep, 'type' => 'issue', 'distributed_on' => '2026-12-02', 'stock_item_ids' => [$this->suitIds()[0]],
        ])->assertCreated();

        $this->getJson("/api/v1/purchases/$id/impact")->assertOk()->assertJsonPath('data.can_delete', false);
        $this->deleteJson("/api/v1/purchases/$id")->assertUnprocessable()->assertJsonValidationErrors('id');
        $this->getJson('/api/v1/stock-items')->assertJsonCount(2, 'data');
    }

    public function test_deleting_a_fabric_purchase_lowers_fabric_and_is_blocked_when_used(): void
    {
        $this->as($this->adminA);
        $m = $this->setup1();
        $fabric = $this->postJson('/api/v1/fabrics', ['name' => 'Cotton', 'unit' => 'm'])->json('data.id');
        $buy = fn () => $this->postJson('/api/v1/purchases', [
            'supplier_id' => $m['supplier'], 'kind' => 'fabric', 'purchased_on' => '2026-12-01', 'paid' => 1000,
            'items' => [['fabric_id' => $fabric, 'quantity' => 10, 'unit_cost' => 100]],
        ])->assertCreated()->json('data.id');

        $first = $buy();
        $this->deleteJson("/api/v1/purchases/$first")->assertOk();
        $this->getJson("/api/v1/fabrics/$fabric")->assertJsonPath('data.quantity', '0');

        $second = $buy();
        $this->postJson('/api/v1/production/batches', [
            'product_id' => $m['product'], 'planned_quantity' => 4, 'started_on' => '2026-12-02',
            'fabrics' => [['fabric_id' => $fabric, 'quantity' => 8]],
        ])->assertCreated();

        $this->getJson("/api/v1/purchases/$second/impact")->assertJsonPath('data.can_delete', false);
        $this->deleteJson("/api/v1/purchases/$second")->assertUnprocessable();
        $this->getJson("/api/v1/fabrics/$fabric")->assertJsonPath('data.quantity', '2');
    }

    public function test_deleting_a_batch_gives_fabric_back_and_removes_finished_suits(): void
    {
        $this->as($this->adminA);
        $m = $this->setup1();
        $fabric = $this->postJson('/api/v1/fabrics', ['name' => 'Cotton', 'unit' => 'm'])->json('data.id');
        $this->postJson('/api/v1/purchases', [
            'supplier_id' => $m['supplier'], 'kind' => 'fabric', 'purchased_on' => '2026-12-01', 'paid' => 1000,
            'items' => [['fabric_id' => $fabric, 'quantity' => 10, 'unit_cost' => 100]],
        ])->assertCreated();

        $batch = $this->postJson('/api/v1/production/batches', [
            'product_id' => $m['product'], 'planned_quantity' => 3, 'started_on' => '2026-12-02',
            'fabrics' => [['fabric_id' => $fabric, 'quantity' => 6]],
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/production/batches/$batch/complete", ['good_quantity' => 3])->assertOk();
        $this->getJson("/api/v1/fabrics/$fabric")->assertJsonPath('data.quantity', '4');
        $this->getJson('/api/v1/stock-items')->assertJsonCount(3, 'data');

        $this->putJson("/api/v1/production/batches/$batch", ['notes' => 'Eid lot'])->assertOk()->assertJsonPath('data.notes', 'Eid lot');
        $this->getJson("/api/v1/production/batches/$batch/impact")->assertOk()->assertJsonPath('data.can_delete', true);
        $this->deleteJson("/api/v1/production/batches/$batch")->assertOk();

        $this->getJson("/api/v1/fabrics/$fabric")->assertJsonPath('data.quantity', '10');
        $this->getJson('/api/v1/stock-items')->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/production/batches/$batch")->assertNotFound();
    }

    public function test_deleting_a_distribution_moves_suits_back_unless_they_were_sold(): void
    {
        $this->as($this->adminA);
        $m = $this->setup1();
        $this->buy($m);
        [$one, $two] = $this->suitIds();
        $rep = $this->postJson('/api/v1/representatives', ['name' => 'Ali'])->json('data.id');

        $first = $this->postJson('/api/v1/distributions', [
            'representative_id' => $rep, 'type' => 'issue', 'distributed_on' => '2026-12-02', 'stock_item_ids' => [$one],
        ])->assertCreated()->json('data.id');
        $second = $this->postJson('/api/v1/distributions', [
            'representative_id' => $rep, 'type' => 'issue', 'distributed_on' => '2026-12-02', 'stock_item_ids' => [$two],
        ])->assertCreated()->json('data.id');

        $this->putJson("/api/v1/distributions/$first", ['note' => 'Morning'])->assertOk()->assertJsonPath('data.note', 'Morning');

        $this->postJson('/api/v1/sales', [
            'representative_id' => $rep, 'sold_on' => '2026-12-03', 'payment_type' => 'cash', 'stock_item_ids' => [$two],
        ])->assertCreated();

        $this->getJson("/api/v1/distributions/$second/impact")->assertJsonPath('data.can_delete', false);
        $this->deleteJson("/api/v1/distributions/$second")->assertUnprocessable();

        $this->deleteJson("/api/v1/distributions/$first")->assertOk();
        $this->getJson("/api/v1/stock-items/$one")->assertJsonPath('data.status', 'in_warehouse');
        $this->getJson("/api/v1/distributions/$first")->assertNotFound();
    }

    public function test_deleting_a_credit_sale_restores_stock_and_the_customer_balance(): void
    {
        $this->as($this->adminA);
        $m = $this->setup1();
        $this->buy($m);
        [$one] = $this->suitIds();
        $customer = $this->postJson('/api/v1/customers', ['name' => 'Bashir'])->json('data.id');

        $sale = $this->postJson('/api/v1/sales', [
            'customer_id' => $customer, 'sold_on' => '2026-12-03', 'payment_type' => 'credit', 'paid' => 2000, 'stock_item_ids' => [$one],
        ])->assertCreated()->json('data.id');
        $this->getJson("/api/v1/customers/$customer")->assertJsonPath('data.balance', 7000);

        $this->putJson("/api/v1/sales/$sale", ['paid' => 4000, 'note' => 'Part payment'])->assertOk()
            ->assertJsonPath('data.paid', 4000)->assertJsonPath('data.note', 'Part payment')
            ->assertJsonStructure(['effects']);
        $this->getJson("/api/v1/customers/$customer")->assertJsonPath('data.balance', 5000);
        $this->putJson("/api/v1/sales/$sale", ['paid' => 99999])->assertUnprocessable()->assertJsonValidationErrors('paid');

        $effects = $this->getJson("/api/v1/sales/$sale/impact")->assertOk()->assertJsonPath('data.can_delete', true)->json('data.effects');
        $this->assertNotEmpty($effects);

        $this->deleteJson("/api/v1/sales/$sale")->assertOk()->assertJsonStructure(['effects']);

        $this->getJson("/api/v1/sales/$sale")->assertNotFound();
        $this->getJson("/api/v1/stock-items/$one")->assertJsonPath('data.status', 'in_warehouse');
        $this->getJson("/api/v1/customers/$customer")->assertJsonPath('data.balance', 0);
    }

    public function test_deleting_a_sale_with_a_return_keeps_the_returned_suit_in_stock(): void
    {
        $this->as($this->adminA);
        $m = $this->setup1();
        $this->buy($m);
        [$one, $two] = $this->suitIds();
        $customer = $this->postJson('/api/v1/customers', ['name' => 'Bashir'])->json('data.id');

        $sale = $this->postJson('/api/v1/sales', [
            'customer_id' => $customer, 'sold_on' => '2026-12-03', 'payment_type' => 'cash', 'stock_item_ids' => [$one, $two],
        ])->assertCreated()->json('data');
        $this->postJson("/api/v1/sales/{$sale['id']}/returns", [
            'returned_on' => '2026-12-04', 'sale_item_ids' => [$sale['items'][0]['id']],
        ])->assertCreated();

        $this->deleteJson("/api/v1/sales/{$sale['id']}")->assertOk();

        $this->getJson('/api/v1/stock-items?status=in_warehouse')->assertJsonCount(2, 'data');
        $this->getJson("/api/v1/customers/$customer")->assertJsonPath('data.balance', 0);
    }

    public function test_another_business_cannot_see_or_change_these_records(): void
    {
        $this->as($this->adminA);
        $m = $this->setup1();
        $purchase = $this->buy($m);
        [$one] = $this->suitIds();
        $sale = $this->postJson('/api/v1/sales', [
            'sold_on' => '2026-12-03', 'payment_type' => 'cash', 'stock_item_ids' => [$one],
        ])->assertCreated()->json('data.id');

        $this->as($this->adminB);
        $this->getJson("/api/v1/purchases/$purchase/impact")->assertNotFound();
        $this->deleteJson("/api/v1/purchases/$purchase")->assertNotFound();
        $this->putJson("/api/v1/purchases/$purchase", ['notes' => 'x'])->assertNotFound();
        $this->getJson("/api/v1/sales/$sale/impact")->assertNotFound();
        $this->deleteJson("/api/v1/sales/$sale")->assertNotFound();
        $this->deleteJson('/api/v1/distributions/1')->assertNotFound();
        $this->deleteJson('/api/v1/production/batches/1')->assertNotFound();

        $this->as($this->adminA);
        $this->getJson("/api/v1/sales/$sale")->assertOk();
    }
}
