<?php

namespace Tests\Feature\Api\V1;

use App\Models\Business;
use App\Models\StockItem;
use App\Models\User;
use App\Support\Access\RoleTemplates;
use App\Support\Features;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesBusinesses;
use Tests\TestCase;

class PurchasingInventoryTest extends TestCase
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

    private function supplier(string $name = 'Noor Textiles'): int
    {
        return $this->postJson('/api/v1/suppliers', ['name' => $name, 'phone' => '0300 1111111'])
            ->assertCreated()->json('data.id');
    }

    private function product(string $name = 'Two piece', ?string $code = null, int $price = 9000): int
    {
        return $this->postJson('/api/v1/products', [
            'name' => $name, 'code' => $code, 'cost_price' => 6000, 'selling_price' => $price,
        ])->assertCreated()->json('data.id');
    }

    private function fabric(string $name = 'Cotton'): int
    {
        return $this->postJson('/api/v1/fabrics', ['name' => $name, 'unit' => 'm'])
            ->assertCreated()->json('data.id');
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function buySuits(int $supplier, int $product, int $quantity = 3, array $extra = []): array
    {
        return $this->postJson('/api/v1/purchases', array_merge([
            'supplier_id' => $supplier,
            'kind' => 'finished',
            'purchased_on' => '2026-12-01',
            'paid' => $quantity * 6000,
            'items' => [['product_id' => $product, 'quantity' => $quantity, 'unit_cost' => 6000]],
        ], $extra))->assertCreated()->json('data');
    }

    public function test_suppliers_are_managed_and_searched(): void
    {
        $this->as($this->adminA);
        $id = $this->supplier();
        $this->supplier('Zeta Cloth');

        $this->putJson("/api/v1/suppliers/$id", ['name' => 'Noor Fabrics', 'opening_balance' => 5000])
            ->assertOk()->assertJsonPath('data.name', 'Noor Fabrics')->assertJsonPath('data.opening_balance', 5000);

        $this->getJson('/api/v1/suppliers?q=Noor')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/suppliers')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson("/api/v1/suppliers/$id")->assertOk()->assertJsonPath('data.phone', '0300 1111111');
    }

    public function test_one_business_cannot_see_or_change_anothers_records(): void
    {
        $this->as($this->adminA);
        $supplier = $this->supplier();
        $product = $this->product();
        $fabric = $this->fabric();
        $purchase = $this->buySuits($supplier, $product);
        $item = StockItem::query()->withoutGlobalScopes()->firstOrFail();

        $this->as($this->adminB);
        $this->getJson("/api/v1/suppliers/$supplier")->assertNotFound();
        $this->putJson("/api/v1/suppliers/$supplier", ['name' => 'Hacked'])->assertNotFound();
        $this->getJson("/api/v1/products/$product")->assertNotFound();
        $this->putJson("/api/v1/fabrics/$fabric", ['name' => 'Hacked'])->assertNotFound();
        $this->getJson('/api/v1/purchases/'.$purchase['id'])->assertNotFound();
        $this->getJson("/api/v1/stock-items/{$item->id}")->assertNotFound();
        $this->getJson("/api/v1/stock-items/barcode/{$item->barcode}")->assertNotFound();
        $this->getJson("/api/v1/suppliers/$supplier/ledger")->assertNotFound();

        $this->getJson('/api/v1/suppliers')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/stock-items')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/inventory/summary')->assertOk()->assertJsonPath('data.by_status', []);
    }

    public function test_records_of_another_business_cannot_be_referenced(): void
    {
        $this->as($this->adminB);
        $foreignSupplier = $this->supplier('Beta Supplier');
        $foreignProduct = $this->product('Beta suit');

        $this->as($this->adminA);
        $product = $this->product();

        $this->postJson('/api/v1/purchases', [
            'supplier_id' => $foreignSupplier, 'kind' => 'finished', 'purchased_on' => '2026-12-01',
            'items' => [['product_id' => $product, 'quantity' => 1, 'unit_cost' => 100]],
        ])->assertUnprocessable()->assertJsonValidationErrors('supplier_id');

        $supplier = $this->supplier();
        $this->postJson('/api/v1/purchases', [
            'supplier_id' => $supplier, 'kind' => 'finished', 'purchased_on' => '2026-12-01',
            'items' => [['product_id' => $foreignProduct, 'quantity' => 1, 'unit_cost' => 100]],
        ])->assertUnprocessable()->assertJsonValidationErrors('items.0.product_id');
    }

    public function test_a_product_code_is_unique_only_inside_its_business(): void
    {
        $this->as($this->adminA);
        $this->product('Two piece', 'TP-1');
        $this->postJson('/api/v1/products', ['name' => 'Other', 'code' => 'TP-1'])
            ->assertUnprocessable()->assertJsonValidationErrors('code');

        $this->as($this->adminB);
        $this->postJson('/api/v1/products', ['name' => 'Two piece', 'code' => 'TP-1'])->assertCreated();
    }

    public function test_buying_finished_suits_puts_barcoded_suits_in_the_warehouse(): void
    {
        $this->as($this->adminA);
        $supplier = $this->supplier();
        $product = $this->product();

        $purchase = $this->buySuits($supplier, $product, 3, ['paid' => 18000]);

        $this->assertSame(18000, $purchase['total']);
        $this->assertSame(0, $purchase['due']);
        $this->assertSame('3', $purchase['items'][0]['quantity']);

        $items = StockItem::query()->withoutGlobalScopes()->orderBy('id')->get();
        $this->assertSame(['SF000001', 'SF000002', 'SF000003'], $items->pluck('barcode')->all());
        $this->assertSame([9000], $items->pluck('selling_price')->unique()->values()->all());
        $this->assertSame([StockItem::IN_WAREHOUSE], $items->pluck('status')->unique()->values()->all());

        $this->getJson('/api/v1/stock-items?status=in_warehouse')->assertOk()->assertJsonCount(3, 'data');
        $this->getJson('/api/v1/inventory/summary')->assertOk()
            ->assertJsonPath('data.by_status.in_warehouse.items', 3)
            ->assertJsonPath('data.by_status.in_warehouse.cost_value', 18000)
            ->assertJsonPath('data.by_product.0.in_warehouse', 3);
    }

    public function test_barcodes_continue_the_sequence_and_can_be_supplied(): void
    {
        $this->as($this->adminA);
        $supplier = $this->supplier();
        $product = $this->product();

        $this->buySuits($supplier, $product, 2);
        $this->postJson('/api/v1/purchases', [
            'supplier_id' => $supplier, 'kind' => 'finished', 'purchased_on' => '2026-12-02', 'paid' => 12000,
            'items' => [['product_id' => $product, 'quantity' => 2, 'unit_cost' => 6000, 'barcodes' => ['MY-1', 'MY-2']]],
        ])->assertCreated();
        $this->buySuits($supplier, $product, 1);

        $codes = StockItem::query()->withoutGlobalScopes()->orderBy('id')->pluck('barcode')->all();
        $this->assertSame(['SF000001', 'SF000002', 'MY-1', 'MY-2', 'SF000003'], $codes);

        $this->postJson('/api/v1/purchases', [
            'supplier_id' => $supplier, 'kind' => 'finished', 'purchased_on' => '2026-12-02', 'paid' => 6000,
            'items' => [['product_id' => $product, 'quantity' => 1, 'unit_cost' => 6000, 'barcodes' => ['MY-1']]],
        ])->assertUnprocessable();
    }

    public function test_the_same_barcode_can_exist_in_two_businesses(): void
    {
        $this->as($this->adminA);
        $this->buySuits($this->supplier(), $this->product());

        $this->as($this->adminB);
        $this->buySuits($this->supplier(), $this->product());

        $this->assertSame(2, StockItem::query()->withoutGlobalScopes()->where('barcode', 'SF000001')->count());
    }

    public function test_buying_fabric_keeps_a_weighted_average_cost(): void
    {
        $this->as($this->adminA);
        $supplier = $this->supplier();
        $fabric = $this->fabric();

        foreach ([['10', 100], ['10', 200]] as [$qty, $cost]) {
            $this->postJson('/api/v1/purchases', [
                'supplier_id' => $supplier, 'kind' => 'fabric', 'purchased_on' => '2026-12-01',
                'paid' => (int) $qty * $cost,
                'items' => [['fabric_id' => $fabric, 'quantity' => $qty, 'unit_cost' => $cost]],
            ])->assertCreated();
        }

        $this->getJson("/api/v1/fabrics/$fabric")->assertOk()
            ->assertJsonPath('data.quantity', '20')
            ->assertJsonPath('data.average_cost', 150);
    }

    public function test_fabric_quantities_accept_three_decimals(): void
    {
        $this->as($this->adminA);
        $fabric = $this->fabric();

        $this->postJson('/api/v1/purchases', [
            'supplier_id' => $this->supplier(), 'kind' => 'fabric', 'purchased_on' => '2026-12-01',
            'paid' => 1250,
            'items' => [['fabric_id' => $fabric, 'quantity' => '12.5', 'unit_cost' => 100]],
        ])->assertCreated()->assertJsonPath('data.total', 1250)->assertJsonPath('data.items.0.quantity', '12.5');

        $this->getJson("/api/v1/fabrics/$fabric")->assertJsonPath('data.quantity', '12.5');
    }

    public function test_fabric_stock_can_be_adjusted_with_a_reason(): void
    {
        $this->as($this->adminA);
        $fabric = $this->fabric();

        $this->postJson("/api/v1/fabrics/$fabric/adjust", ['quantity' => '10', 'reason' => 'Opening stock'])
            ->assertOk()->assertJsonPath('data.quantity', '10');
        $this->postJson("/api/v1/fabrics/$fabric/adjust", ['quantity' => '-2.5', 'reason' => 'Damaged'])
            ->assertOk()->assertJsonPath('data.quantity', '7.5');
        $this->postJson("/api/v1/fabrics/$fabric/adjust", ['quantity' => '-100', 'reason' => 'Too much'])
            ->assertUnprocessable();
        $this->postJson("/api/v1/fabrics/$fabric/adjust", ['quantity' => '1'])->assertUnprocessable();

        $this->getJson("/api/v1/stock-movements?fabric_id=$fabric")->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_paying_more_than_the_total_is_refused(): void
    {
        $this->as($this->adminA);

        $this->postJson('/api/v1/purchases', [
            'supplier_id' => $this->supplier(), 'kind' => 'finished', 'purchased_on' => '2026-12-01', 'paid' => 99999,
            'items' => [['product_id' => $this->product(), 'quantity' => 1, 'unit_cost' => 6000]],
        ])->assertUnprocessable()->assertJsonValidationErrors('paid');

        $this->assertSame(0, StockItem::query()->withoutGlobalScopes()->count());
    }

    public function test_suits_are_counted_in_whole_numbers(): void
    {
        $this->as($this->adminA);

        $this->postJson('/api/v1/purchases', [
            'supplier_id' => $this->supplier(), 'kind' => 'finished', 'purchased_on' => '2026-12-01', 'paid' => 0,
            'items' => [['product_id' => $this->product(), 'quantity' => '1.5', 'unit_cost' => 6000]],
        ])->assertUnprocessable();

        $this->assertSame(0, StockItem::query()->withoutGlobalScopes()->count());
    }

    public function test_unpaid_purchases_are_a_ledger_that_payments_reduce(): void
    {
        $this->as($this->adminA);
        $supplier = $this->supplier();
        $this->putJson("/api/v1/suppliers/$supplier", ['opening_balance' => 1000])->assertOk();

        $purchase = $this->buySuits($supplier, $this->product(), 2, ['paid' => 3000]);
        $this->assertSame(9000, $purchase['due']);

        $this->getJson("/api/v1/suppliers/$supplier/ledger")->assertOk()->assertJsonPath('data.balance', 10000);

        $this->postJson('/api/v1/supplier-payments', [
            'supplier_id' => $supplier, 'purchase_id' => $purchase['id'], 'amount' => 5000, 'paid_on' => '2026-12-02',
        ])->assertCreated()->assertJsonPath('data.amount', 5000);

        $this->getJson('/api/v1/purchases/'.$purchase['id'])->assertJsonPath('data.due', 4000);
        $this->getJson("/api/v1/suppliers/$supplier/ledger")->assertJsonPath('data.balance', 5000);

        $this->postJson('/api/v1/supplier-payments', [
            'supplier_id' => $supplier, 'purchase_id' => $purchase['id'], 'amount' => 5000, 'paid_on' => '2026-12-02',
        ])->assertUnprocessable()->assertJsonValidationErrors('amount');

        // A payment that is not tied to one purchase still reduces what is owed.
        $this->postJson('/api/v1/supplier-payments', [
            'supplier_id' => $supplier, 'amount' => 5000, 'paid_on' => '2026-12-03',
        ])->assertCreated();
        $this->getJson("/api/v1/suppliers/$supplier/ledger")->assertJsonPath('data.balance', 0);
    }

    public function test_pay_later_can_be_switched_off_for_a_business(): void
    {
        $this->feature($this->a, Features::SUPPLIER_CREDIT, false);
        $this->as($this->adminA);
        $supplier = $this->supplier();
        $product = $this->product();

        $this->postJson('/api/v1/purchases', [
            'supplier_id' => $supplier, 'kind' => 'finished', 'purchased_on' => '2026-12-01', 'paid' => 1000,
            'items' => [['product_id' => $product, 'quantity' => 1, 'unit_cost' => 6000]],
        ])->assertForbidden();

        // Paid in full still works.
        $this->buySuits($supplier, $product, 1);
        $this->postJson('/api/v1/supplier-payments', [
            'supplier_id' => $supplier, 'amount' => 100, 'paid_on' => '2026-12-02',
        ])->assertForbidden();
    }

    public function test_manufacturing_off_hides_fabric(): void
    {
        $this->as($this->adminA);
        $supplier = $this->supplier();
        $fabric = $this->fabric();

        $this->feature($this->a, Features::MANUFACTURING, false);
        $this->as($this->adminA);

        $this->getJson('/api/v1/fabrics')->assertForbidden();
        $this->postJson("/api/v1/fabrics/$fabric/adjust", ['quantity' => '1', 'reason' => 'x'])->assertForbidden();
        $this->postJson('/api/v1/purchases', [
            'supplier_id' => $supplier, 'kind' => 'fabric', 'purchased_on' => '2026-12-01', 'paid' => 100,
            'items' => [['fabric_id' => $fabric, 'quantity' => 1, 'unit_cost' => 100]],
        ])->assertForbidden();
    }

    public function test_suits_can_be_returned_to_a_supplier_for_credit(): void
    {
        $this->as($this->adminA);
        $supplier = $this->supplier();
        $this->buySuits($supplier, $this->product(), 2);
        $first = StockItem::query()->withoutGlobalScopes()->orderBy('id')->firstOrFail();

        $this->postJson('/api/v1/supplier-returns', [
            'supplier_id' => $supplier, 'returned_on' => '2026-12-03', 'note' => 'Torn',
            'items' => [['stock_item_id' => $first->id]],
        ])->assertCreated()->assertJsonPath('data.amount', 6000);

        $this->assertSame(StockItem::RETURNED_TO_SUPPLIER, $first->fresh()->status);
        $this->getJson("/api/v1/suppliers/$supplier/ledger")->assertJsonPath('data.balance', -6000);

        $this->postJson('/api/v1/supplier-returns', [
            'supplier_id' => $supplier, 'returned_on' => '2026-12-03',
            'items' => [['stock_item_id' => $first->id]],
        ])->assertUnprocessable();
    }

    public function test_fabric_can_be_returned_to_a_supplier(): void
    {
        $this->as($this->adminA);
        $supplier = $this->supplier();
        $fabric = $this->fabric();
        $this->postJson('/api/v1/purchases', [
            'supplier_id' => $supplier, 'kind' => 'fabric', 'purchased_on' => '2026-12-01', 'paid' => 1000,
            'items' => [['fabric_id' => $fabric, 'quantity' => 10, 'unit_cost' => 100]],
        ])->assertCreated();

        $this->postJson('/api/v1/supplier-returns', [
            'supplier_id' => $supplier, 'returned_on' => '2026-12-02',
            'items' => [['fabric_id' => $fabric, 'quantity' => '4']],
        ])->assertCreated()->assertJsonPath('data.amount', 400);

        $this->getJson("/api/v1/fabrics/$fabric")->assertJsonPath('data.quantity', '6');
        $this->getJson("/api/v1/suppliers/$supplier/ledger")->assertJsonPath('data.balance', -400);
    }

    public function test_supplier_returns_can_be_switched_off(): void
    {
        $this->feature($this->a, Features::SUPPLIER_RETURNS, false);
        $this->as($this->adminA);
        $supplier = $this->supplier();
        $this->buySuits($supplier, $this->product(), 1);
        $item = StockItem::query()->withoutGlobalScopes()->firstOrFail();

        $this->postJson('/api/v1/supplier-returns', [
            'supplier_id' => $supplier, 'returned_on' => '2026-12-03', 'items' => [['stock_item_id' => $item->id]],
        ])->assertForbidden();
    }

    public function test_suits_can_be_written_off_with_a_reason(): void
    {
        $this->as($this->adminA);
        $this->buySuits($this->supplier(), $this->product(), 2);
        $ids = StockItem::query()->withoutGlobalScopes()->orderBy('id')->pluck('id')->all();

        $this->postJson('/api/v1/stock-items/write-off', ['ids' => $ids])->assertUnprocessable();
        $this->postJson('/api/v1/stock-items/write-off', ['ids' => [$ids[0]], 'reason' => 'Moth damage'])
            ->assertOk()->assertJsonPath('data.0.status', 'written_off')
            ->assertJsonPath('data.0.write_off_reason', 'Moth damage');

        $this->postJson('/api/v1/stock-items/write-off', ['ids' => [$ids[0]], 'reason' => 'Again'])->assertUnprocessable();
        $this->getJson("/api/v1/stock-movements?stock_item_id={$ids[0]}")
            ->assertOk()->assertJsonPath('data.0.type', 'written_off')->assertJsonCount(2, 'data');
    }

    public function test_only_warehouse_suits_can_be_written_off(): void
    {
        $this->as($this->adminA);
        $this->buySuits($this->supplier(), $this->product(), 1);
        $item = StockItem::query()->withoutGlobalScopes()->firstOrFail();
        $item->forceFill(['status' => StockItem::WITH_REPRESENTATIVE])->save();

        $this->postJson('/api/v1/stock-items/write-off', ['ids' => [$item->id], 'reason' => 'Lost'])
            ->assertUnprocessable();
        $this->assertSame(StockItem::WITH_REPRESENTATIVE, $item->fresh()->status);
    }

    public function test_write_offs_and_labels_can_be_switched_off(): void
    {
        $this->as($this->adminA);
        $this->buySuits($this->supplier(), $this->product(), 1);
        $item = StockItem::query()->withoutGlobalScopes()->firstOrFail();

        $this->feature($this->a, Features::STOCK_WRITE_OFFS, false);
        $this->feature($this->a, Features::BARCODE_LABELS, false);
        $this->as($this->adminA);

        $this->postJson('/api/v1/stock-items/write-off', ['ids' => [$item->id], 'reason' => 'x'])->assertForbidden();
        $this->getJson("/api/v1/stock-items/labels?ids[]={$item->id}")->assertForbidden();
    }

    public function test_stock_can_be_searched_looked_up_updated_and_labelled(): void
    {
        $this->as($this->adminA);
        $this->buySuits($this->supplier(), $this->product('Waistcoat', 'WC'), 2, ['items' => [
            ['product_id' => $this->product('Waistcoat', 'WC2'), 'quantity' => 2, 'unit_cost' => 4000, 'size' => 'L', 'color' => 'Navy'],
        ], 'paid' => 8000]);
        $item = StockItem::query()->withoutGlobalScopes()->orderBy('id')->firstOrFail();

        $this->getJson('/api/v1/stock-items?q=000002')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/stock-items/barcode/{$item->barcode}")
            ->assertOk()->assertJsonPath('data.id', $item->id)->assertJsonPath('data.size', 'L')
            ->assertJsonPath('data.product.name', 'Waistcoat');

        $this->putJson("/api/v1/stock-items/{$item->id}", ['selling_price' => 7500, 'notes' => 'Window display'])
            ->assertOk()->assertJsonPath('data.selling_price', 7500);
        $this->putJson("/api/v1/stock-items/{$item->id}", ['status' => 'sold'])->assertOk()
            ->assertJsonPath('data.status', 'in_warehouse');

        $this->getJson("/api/v1/stock-items/labels?ids[]={$item->id}")->assertOk()
            ->assertJsonPath('data.0.barcode', $item->barcode)
            ->assertJsonPath('data.0.selling_price', 7500)
            ->assertJsonPath('data.0.color', 'Navy');

        // a comma separated list works too, as sent by the app
        $this->getJson("/api/v1/stock-items/labels?ids={$item->id},999999")->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.barcode', $item->barcode);
    }

    public function test_every_purchase_is_recorded_in_the_movement_log(): void
    {
        $this->as($this->adminA);
        $this->buySuits($this->supplier(), $this->product(), 2);

        $this->getJson('/api/v1/stock-movements?type=received')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_a_representative_cannot_buy_stock_or_see_cost_prices(): void
    {
        $this->as($this->adminA);
        $this->buySuits($this->supplier(), $this->product(), 1);
        $rep = $this->userWithRole($this->a, RoleTemplates::REPRESENTATIVE);

        $this->as($rep);
        $this->postJson('/api/v1/purchases', [])->assertForbidden();
        $this->postJson('/api/v1/suppliers', ['name' => 'X'])->assertForbidden();
        $this->postJson('/api/v1/stock-items/write-off', ['ids' => [1], 'reason' => 'x'])->assertForbidden();

        $this->getJson('/api/v1/stock-items')->assertOk()
            ->assertJsonPath('data.0.selling_price', 9000)
            ->assertJsonMissingPath('data.0.cost_price');

        $this->as($this->adminA);
        $this->getJson('/api/v1/stock-items')->assertJsonPath('data.0.cost_price', 6000);
    }

    public function test_an_accountant_can_pay_suppliers_but_not_buy(): void
    {
        $this->as($this->adminA);
        $supplier = $this->supplier();
        $this->buySuits($supplier, $this->product(), 1, ['paid' => 1000]);
        $accountant = $this->userWithRole($this->a, RoleTemplates::ACCOUNTANT);

        $this->as($accountant);
        $this->postJson('/api/v1/supplier-payments', [
            'supplier_id' => $supplier, 'amount' => 500, 'paid_on' => '2026-12-02',
        ])->assertCreated();
        $this->postJson('/api/v1/purchases', [
            'supplier_id' => $supplier, 'kind' => 'finished', 'purchased_on' => '2026-12-02',
            'items' => [['product_id' => 1, 'quantity' => 1, 'unit_cost' => 1]],
        ])->assertForbidden();
        $this->getJson('/api/v1/purchases')->assertOk();
    }

    public function test_signed_out_requests_are_refused(): void
    {
        $this->getJson('/api/v1/suppliers')->assertUnauthorized();
        $this->getJson('/api/v1/stock-items')->assertUnauthorized();
    }
}
