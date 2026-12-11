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

class SalesTest extends TestCase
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
    private function stock(Business $business, int $count, int $price = 9000): array
    {
        return app(TenantContext::class)->runAs($business, function () use ($count, $price): array {
            $product = Product::query()->create(['name' => 'Two piece', 'selling_price' => $price]);

            return collect(range(1, $count))
                ->map(fn () => app(StockService::class)->receive($product, 5000, $price, [], 'purchase', null, null))
                ->all();
        });
    }

    private function customer(array $extra = []): int
    {
        return $this->postJson('/api/v1/customers', array_merge(['name' => 'Bashir'], $extra))->assertCreated()->json('data.id');
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function sell(int $customer, StockItem $item, array $extra = [])
    {
        return $this->postJson('/api/v1/sales', array_merge([
            'customer_id' => $customer, 'sold_on' => '2026-12-04', 'payment_type' => 'cash', 'barcodes' => [$item->barcode],
        ], $extra));
    }

    public function test_cash_sale_sells_the_suit_and_leaves_nothing_owed(): void
    {
        [$item] = $this->stock($this->a, 1);
        $this->as($this->adminA);
        $customer = $this->customer();

        $id = $this->sell($customer, $item)->assertCreated()
            ->assertJsonPath('data.total', 9000)->assertJsonPath('data.paid', 9000)->assertJsonPath('data.due', 0)
            ->assertJsonCount(1, 'data.items')->json('data.id');

        $this->getJson("/api/v1/stock-items/{$item->id}")->assertJsonPath('data.status', 'sold');
        $this->getJson("/api/v1/customers/$customer")->assertJsonPath('data.balance', 0);
        $this->getJson("/api/v1/sales/$id")->assertOk()->assertJsonPath('data.returns', []);
        $this->getJson('/api/v1/sales?payment_type=cash')->assertOk()->assertJsonCount(1, 'data');

        $this->sell($customer, $item)->assertUnprocessable()->assertJsonValidationErrors('items');
    }

    public function test_credit_sale_discount_recovery_and_ledger(): void
    {
        [$one, $two] = $this->stock($this->a, 2);
        $this->as($this->adminA);
        $customer = $this->customer(['opening_balance' => 1000]);

        $this->sell($customer, $one, ['payment_type' => 'credit', 'discount' => 1000, 'paid' => 2000])->assertCreated()
            ->assertJsonPath('data.total', 8000)->assertJsonPath('data.due', 6000);
        $this->getJson("/api/v1/customers/$customer")->assertJsonPath('data.balance', 7000);

        $this->postJson('/api/v1/recoveries', ['customer_id' => $customer, 'amount' => 3000, 'received_on' => '2026-12-05'])
            ->assertCreated()->assertJsonPath('data.amount', 3000);
        $this->getJson("/api/v1/customers/$customer/ledger")->assertOk()
            ->assertJsonPath('data.balance', 4000)->assertJsonPath('data.opening_balance', 1000)->assertJsonCount(2, 'data.entries')
            ->assertJsonPath('data.entries.1.balance', 4000);
        $this->getJson('/api/v1/recoveries')->assertOk()->assertJsonCount(1, 'data');

        $this->sell($customer, $two, ['discount' => 99999])->assertUnprocessable()->assertJsonValidationErrors('discount');
        $this->sell($customer, $two, ['payment_type' => 'credit', 'paid' => 99999])->assertUnprocessable()->assertJsonValidationErrors('paid');
    }

    public function test_credit_limit_is_enforced_only_when_the_option_is_on(): void
    {
        [$one] = $this->stock($this->a, 1);
        $this->as($this->adminA);
        $customer = $this->customer(['credit_limit' => 5000]);

        $this->sell($customer, $one, ['payment_type' => 'credit'])->assertUnprocessable()->assertJsonValidationErrors('customer_id');

        $this->feature($this->a, Features::CREDIT_LIMITS, false);
        $this->as($this->adminA);
        $this->sell($customer, $one, ['payment_type' => 'credit'])->assertCreated();
    }

    public function test_options_turned_off_by_the_platform_are_refused(): void
    {
        [$one, $two, $three] = $this->stock($this->a, 3);
        $this->as($this->adminA);
        $customer = $this->customer();

        $this->feature($this->a, Features::CREDIT_SALES, false);
        $this->as($this->adminA);
        $this->sell($customer, $one, ['payment_type' => 'credit'])->assertForbidden();
        $this->postJson('/api/v1/recoveries', ['customer_id' => $customer, 'amount' => 100, 'received_on' => '2026-12-05'])->assertForbidden();

        $this->feature($this->a, Features::DISCOUNTS, false);
        $this->as($this->adminA);
        $this->sell($customer, $two, ['discount' => 100])->assertForbidden();
        $this->sell($customer, $three)->assertCreated();
    }

    public function test_selling_needs_the_permission(): void
    {
        [$one] = $this->stock($this->a, 1);
        $this->as($this->adminA);
        $customer = $this->customer();

        $seller = $this->userWithRole($this->a, RoleTemplates::WAREHOUSE);
        $this->as($seller);
        $this->sell($customer, $one)->assertForbidden();
    }

    public function test_return_puts_the_suit_back_and_lowers_the_balance(): void
    {
        [$one, $two] = $this->stock($this->a, 2);
        $this->as($this->adminA);
        $customer = $this->customer();
        $sale = $this->postJson('/api/v1/sales', [
            'customer_id' => $customer, 'sold_on' => '2026-12-04', 'payment_type' => 'credit', 'discount' => 2000, 'paid' => 4000,
            'barcodes' => [$one->barcode, $two->barcode],
        ])->assertCreated()->assertJsonPath('data.total', 16000)->json('data');
        $line = $sale['items'][0]['id'];

        $this->postJson("/api/v1/sales/{$sale['id']}/returns", ['returned_on' => '2026-12-06', 'sale_item_ids' => [$line], 'refund_amount' => 9999])
            ->assertUnprocessable()->assertJsonValidationErrors('refund_amount');
        $this->postJson("/api/v1/sales/{$sale['id']}/returns", ['returned_on' => '2026-12-06', 'sale_item_ids' => [$line], 'refund_amount' => 1000])
            ->assertCreated()->assertJsonPath('data.credit_amount', 8000)->assertJsonPath('data.refund_amount', 1000);

        // owed 12000 - (8000 - 1000)
        $this->getJson("/api/v1/customers/$customer")->assertJsonPath('data.balance', 5000);
        $this->getJson("/api/v1/sales/{$sale['id']}")->assertJsonCount(1, 'data.returns')->assertJsonPath('data.items.0.returned', true);
        $this->assertSame(StockItem::IN_WAREHOUSE, StockItem::query()->withoutGlobalScopes()->find($sale['items'][0]['stock_item_id'])->status);

        $this->postJson("/api/v1/sales/{$sale['id']}/returns", ['returned_on' => '2026-12-06', 'sale_item_ids' => [$line]])
            ->assertUnprocessable()->assertJsonValidationErrors('sale_item_ids');

        $this->feature($this->a, Features::SALE_RETURNS, false);
        $this->as($this->adminA);
        $this->postJson("/api/v1/sales/{$sale['id']}/returns", ['returned_on' => '2026-12-06', 'sale_item_ids' => [$sale['items'][1]['id']]])->assertForbidden();
    }

    public function test_refund_cannot_be_less_than_what_the_customer_overpaid(): void
    {
        [$one, $two] = $this->stock($this->a, 2);
        $this->as($this->adminA);
        $customer = $this->customer();
        $sale = $this->postJson('/api/v1/sales', [
            'customer_id' => $customer, 'sold_on' => '2026-12-04', 'payment_type' => 'credit', 'paid' => 12000,
            'barcodes' => [$one->barcode, $two->barcode],
        ])->assertCreated()->json('data');

        // total 18000, paid 12000; returning one suit leaves 9000 due, so 3000 must come back
        $first = $sale['items'][0]['id'];
        $this->postJson("/api/v1/sales/{$sale['id']}/returns", ['returned_on' => '2026-12-06', 'sale_item_ids' => [$first], 'refund_amount' => 2999])
            ->assertUnprocessable()->assertJsonValidationErrors('refund_amount');
        $this->postJson("/api/v1/sales/{$sale['id']}/returns", ['returned_on' => '2026-12-06', 'sale_item_ids' => [$first]])
            ->assertCreated()->assertJsonPath('data.refund_amount', 3000);
        $this->getJson("/api/v1/customers/$customer")->assertJsonPath('data.balance', 0);
    }

    public function test_same_client_uuid_is_saved_once(): void
    {
        [$one] = $this->stock($this->a, 1);
        $this->as($this->adminA);
        $customer = $this->customer(['opening_balance' => 100]);

        $first = $this->sell($customer, $one, ['client_uuid' => 'abc-1'])->assertCreated()->json('data.id');
        $this->sell($customer, $one, ['client_uuid' => 'abc-1'])->assertOk()->assertJsonPath('data.id', $first);
        $this->getJson('/api/v1/sales')->assertJsonCount(1, 'data');

        $this->postJson('/api/v1/recoveries', ['client_uuid' => 'r-1', 'customer_id' => $customer, 'amount' => 10, 'received_on' => '2026-12-05'])->assertCreated();
        $this->postJson('/api/v1/recoveries', ['client_uuid' => 'r-1', 'customer_id' => $customer, 'amount' => 10, 'received_on' => '2026-12-05'])->assertOk();
        $this->getJson('/api/v1/recoveries')->assertJsonCount(1, 'data');
    }

    public function test_sell_by_product_and_quantity_without_barcodes(): void
    {
        $this->stock($this->a, 3);
        $this->as($this->adminA);
        $customer = $this->customer();
        $product = $this->getJson('/api/v1/products')->json('data.0.id');

        $this->postJson('/api/v1/sales', [
            'customer_id' => $customer, 'sold_on' => '2026-12-04', 'payment_type' => 'cash', 'lines' => [['product_id' => $product, 'quantity' => 2]],
        ])->assertCreated()->assertJsonPath('data.total', 18000)->assertJsonCount(2, 'data.items');

        $this->postJson('/api/v1/sales', [
            'customer_id' => $customer, 'sold_on' => '2026-12-04', 'payment_type' => 'cash', 'lines' => [['product_id' => $product, 'quantity' => 2]],
        ])->assertUnprocessable()->assertJsonValidationErrors('lines');
        $this->getJson('/api/v1/stock-items?status=in_warehouse')->assertJsonCount(1, 'data');
    }

    public function test_sales_are_tenant_isolated(): void
    {
        [$itemA] = $this->stock($this->a, 1);
        $this->as($this->adminA);
        $customerA = $this->customer(['opening_balance' => 100]);
        $sale = $this->sell($customerA, $itemA)->assertCreated()->json('data.id');
        $recovery = $this->postJson('/api/v1/recoveries', ['customer_id' => $customerA, 'amount' => 10, 'received_on' => '2026-12-05'])->json('data.id');

        $this->as($this->adminB);
        [$itemB] = $this->stock($this->b, 1);
        $this->as($this->adminB);
        $this->getJson("/api/v1/sales/$sale")->assertNotFound();
        $this->getJson("/api/v1/recoveries/$recovery")->assertNotFound();
        $this->getJson("/api/v1/customers/$customerA/ledger")->assertNotFound();
        $this->postJson("/api/v1/sales/$sale/returns", ['returned_on' => '2026-12-06', 'sale_item_ids' => [1]])->assertNotFound();
        $this->getJson('/api/v1/sales')->assertJsonCount(0, 'data');
        $this->sell($customerA, $itemB)->assertUnprocessable()->assertJsonValidationErrors('customer_id');
        $this->postJson('/api/v1/recoveries', ['customer_id' => $customerA, 'amount' => 5, 'received_on' => '2026-12-05'])
            ->assertUnprocessable()->assertJsonValidationErrors('customer_id');
    }

    public function test_a_linked_representative_sells_only_own_stock_to_own_customers(): void
    {
        [$mine, $theirs, $warehouse] = $this->stock($this->a, 3);
        $this->as($this->adminA);
        $login = $this->userWithRole($this->a, RoleTemplates::REPRESENTATIVE);
        $repMine = $this->postJson('/api/v1/representatives', ['name' => 'Ali', 'user_id' => $login->id])->json('data.id');
        $repOther = $this->postJson('/api/v1/representatives', ['name' => 'Omar'])->json('data.id');
        foreach ([[$repMine, $mine], [$repOther, $theirs]] as [$rep, $item]) {
            $this->postJson('/api/v1/distributions', ['representative_id' => $rep, 'type' => 'issue', 'distributed_on' => '2026-12-03', 'barcodes' => [$item->barcode]])->assertCreated();
        }
        $ownCustomer = $this->customer(['representative_id' => $repMine]);
        $otherCustomer = $this->customer(['name' => 'Other', 'representative_id' => $repOther]);

        $this->as($login);
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.representative_id', $repMine);
        $this->sell($ownCustomer, $theirs)->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->sell($ownCustomer, $warehouse)->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->sell($otherCustomer, $mine)->assertUnprocessable()->assertJsonValidationErrors('customer_id');
        $sale = $this->sell($ownCustomer, $mine, ['representative_id' => $repOther])->assertCreated()->assertJsonPath('data.representative_id', $repMine)->json('data.id');
        $this->getJson('/api/v1/sales')->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/customers/$ownCustomer/ledger")->assertOk();
        $this->getJson("/api/v1/customers/$otherCustomer/ledger")->assertNotFound();

        $this->as($this->adminA);
        $this->getJson('/api/v1/sales')->assertJsonCount(1, 'data');

        // a return puts the suit back with the representative
        $line = $this->getJson("/api/v1/sales/$sale")->json('data.items.0.id');
        $this->as($login);
        $this->postJson("/api/v1/sales/$sale/returns", ['returned_on' => '2026-12-06', 'sale_item_ids' => [$line]])->assertCreated();
        $this->getJson('/api/v1/stock-items')->assertJsonCount(1, 'data')->assertJsonPath('data.0.status', 'with_representative');
    }

    public function test_a_list_refuses_an_end_date_before_the_start_date(): void
    {
        $this->actingAs($this->adminA, 'sanctum');

        $this->getJson('/api/v1/sales?from=2026-12-10&to=2026-12-01')
            ->assertStatus(422)
            ->assertJsonValidationErrors('to');

        $this->getJson('/api/v1/sales?from=2026-12-01&to=2026-12-10')->assertOk();
    }

    public function test_the_sale_receipts_option_can_be_switched_off(): void
    {
        $this->assertArrayHasKey(Features::SALE_RECEIPTS, Features::catalogue());
        $this->assertTrue($this->a->featureEnabled(Features::SALE_RECEIPTS));

        $this->a->setFeature(Features::SALE_RECEIPTS, false);
        $this->a->save();

        $this->assertFalse($this->a->fresh()->featureEnabled(Features::SALE_RECEIPTS));
    }

    public function test_a_sale_without_a_customer_is_a_cash_walk_in_sale(): void
    {
        [$one, $two] = $this->stock($this->a, 2);
        $this->as($this->adminA);

        $this->postJson('/api/v1/sales', ['sold_on' => '2026-12-04', 'payment_type' => 'cash', 'barcodes' => [$one->barcode]])
            ->assertCreated()->assertJsonPath('data.customer_id', null)->assertJsonPath('data.due', 0);

        $this->postJson('/api/v1/sales', ['sold_on' => '2026-12-04', 'payment_type' => 'credit', 'paid' => 100, 'barcodes' => [$two->barcode]])
            ->assertUnprocessable()->assertJsonValidationErrors('payment_type');

        $this->getJson('/api/v1/sales')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_recovery_needs_a_customer_who_owes_and_not_more_than_owed(): void
    {
        $this->as($this->adminA);
        $clear = $this->customer();
        $owing = $this->customer(['name' => 'Owes', 'opening_balance' => 500]);

        $this->postJson('/api/v1/recoveries', ['customer_id' => $clear, 'amount' => 100, 'received_on' => '2026-12-05'])
            ->assertUnprocessable()->assertJsonValidationErrors('customer_id');
        $this->postJson('/api/v1/recoveries', ['customer_id' => $owing, 'amount' => 501, 'received_on' => '2026-12-05'])
            ->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->postJson('/api/v1/recoveries', ['customer_id' => $owing, 'amount' => 500, 'received_on' => '2026-12-05'])->assertCreated();
        $this->postJson('/api/v1/recoveries', ['customer_id' => $owing, 'amount' => 1, 'received_on' => '2026-12-05'])
            ->assertUnprocessable()->assertJsonValidationErrors('customer_id');
    }

    public function test_customers_can_be_listed_by_who_owes(): void
    {
        $this->as($this->adminA);
        $this->customer();
        $owing = $this->customer(['name' => 'Owes', 'opening_balance' => 500]);

        $this->getJson('/api/v1/customers')->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/customers?owing=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $owing);
    }
}
