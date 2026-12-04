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

class SyncTest extends TestCase
{
    use CreatesBusinesses, RefreshDatabase;

    private Business $a;

    private Business $b;

    private User $adminA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = $this->business('Alpha Suits');
        $this->b = $this->business('Beta Suits');
        $this->adminA = $this->userWithRole($this->a, RoleTemplates::BUSINESS_ADMIN);
    }

    /**
     * @return list<StockItem>
     */
    private function stock(Business $business, int $count): array
    {
        return app(TenantContext::class)->runAs($business, function () use ($count): array {
            $product = Product::query()->create(['name' => 'Two piece', 'selling_price' => 9000]);

            return collect(range(1, $count))
                ->map(fn () => app(StockService::class)->receive($product, 5000, 9000, [], 'purchase', null, null))
                ->all();
        });
    }

    /**
     * A representative with a login, a customer and two suits issued.
     *
     * @return array{login: User, customer: int, items: list<StockItem>, rep: int}
     */
    private function field(): array
    {
        $items = $this->stock($this->a, 2);
        $this->as($this->adminA);
        $login = $this->userWithRole($this->a, RoleTemplates::REPRESENTATIVE);
        $rep = $this->postJson('/api/v1/representatives', ['name' => 'Ali', 'user_id' => $login->id])->json('data.id');
        $customer = $this->postJson('/api/v1/customers', ['name' => 'Bashir', 'representative_id' => $rep])->json('data.id');
        $this->postJson('/api/v1/distributions', [
            'representative_id' => $rep, 'type' => 'issue', 'distributed_on' => '2026-12-03', 'barcodes' => [$items[0]->barcode, $items[1]->barcode],
        ])->assertCreated();

        return ['login' => $login, 'customer' => $customer, 'items' => $items, 'rep' => $rep];
    }

    public function test_pull_gives_a_representative_only_their_own_data(): void
    {
        $f = $this->field();
        $this->stock($this->a, 1); // still in the warehouse
        $this->as($this->adminA);
        $this->postJson('/api/v1/customers', ['name' => 'Someone else']);

        $this->as($f['login']);
        $data = $this->getJson('/api/v1/sync/pull')->assertOk()->assertJsonCount(1, 'data.customers')->assertJsonCount(2, 'data.stock_items')->json('data');
        $this->assertArrayNotHasKey('cost_price', $data['products'][0]);
        $this->assertArrayNotHasKey('cost_price', $data['stock_items'][0]);
        $this->assertNotEmpty($data['server_time']);

        $this->getJson('/api/v1/sync/pull?since='.urlencode(now()->addDay()->toIso8601String()))->assertOk()->assertJsonCount(0, 'data.customers');
    }

    public function test_push_saves_each_entry_on_its_own_and_is_safe_to_repeat(): void
    {
        $f = $this->field();
        $this->as($f['login']);

        $body = ['operations' => [
            ['type' => 'sale', 'client_uuid' => 's-1', 'data' => ['customer_id' => $f['customer'], 'sold_on' => '2026-12-04', 'payment_type' => 'credit', 'paid' => 1000, 'barcodes' => [$f['items'][0]->barcode]]],
            ['type' => 'sale', 'client_uuid' => 's-2', 'data' => ['customer_id' => $f['customer'], 'sold_on' => '2026-12-04', 'payment_type' => 'cash', 'barcodes' => ['NOPE']]],
            ['type' => 'recovery', 'client_uuid' => 'r-1', 'data' => ['customer_id' => $f['customer'], 'amount' => 500, 'received_on' => '2026-12-04']],
        ]];

        $res = $this->postJson('/api/v1/sync/push', $body)->assertOk()
            ->assertJsonPath('data.0.status', 'created')->assertJsonPath('data.1.status', 'error')->assertJsonPath('data.2.status', 'created');
        $this->assertArrayHasKey('items', $res->json('data.1.errors'));

        $again = $this->postJson('/api/v1/sync/push', $body)->assertOk()
            ->assertJsonPath('data.0.status', 'duplicate')->assertJsonPath('data.2.status', 'duplicate');
        $this->assertSame($res->json('data.0.id'), $again->json('data.0.id'));

        $this->getJson('/api/v1/sales')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/recoveries')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/customers/'.$f['customer'])->assertJsonPath('data.balance', 8000 - 500);
    }

    public function test_push_can_return_a_sale_uploaded_in_the_same_batch(): void
    {
        $f = $this->field();
        $this->as($f['login']);
        $sale = $this->postJson('/api/v1/sync/push', ['operations' => [
            ['type' => 'sale', 'client_uuid' => 's-1', 'data' => ['customer_id' => $f['customer'], 'sold_on' => '2026-12-04', 'payment_type' => 'cash', 'barcodes' => [$f['items'][0]->barcode]]],
        ]])->json('data.0.id');
        $line = $this->getJson("/api/v1/sales/$sale")->json('data.items.0.id');

        $this->postJson('/api/v1/sync/push', ['operations' => [
            ['type' => 'sale_return', 'client_uuid' => 'x-1', 'data' => ['sale_client_uuid' => 's-1', 'returned_on' => '2026-12-05', 'sale_item_ids' => [$line]]],
            ['type' => 'sale_return', 'client_uuid' => 'x-2', 'data' => ['sale_client_uuid' => 'missing', 'returned_on' => '2026-12-05', 'sale_item_ids' => [$line]]],
        ]])->assertOk()->assertJsonPath('data.0.status', 'created')->assertJsonPath('data.1.status', 'error');
    }

    public function test_push_respects_permissions_and_validates_the_envelope(): void
    {
        $this->as($this->userWithRole($this->a, RoleTemplates::PRODUCTION));
        $this->postJson('/api/v1/sync/push', ['operations' => [
            ['type' => 'recovery', 'client_uuid' => 'r-1', 'data' => ['customer_id' => 1, 'amount' => 5, 'received_on' => '2026-12-04']],
        ]])->assertOk()->assertJsonPath('data.0.status', 'error');

        $this->postJson('/api/v1/sync/push', ['operations' => [['type' => 'bogus', 'client_uuid' => 'a', 'data' => []]]])->assertUnprocessable();
        $this->postJson('/api/v1/sync/push', [])->assertUnprocessable();
    }

    public function test_sync_can_be_switched_off_and_is_tenant_safe(): void
    {
        $f = $this->field();
        $this->as($this->userWithRole($this->b, RoleTemplates::BUSINESS_ADMIN));
        $this->getJson('/api/v1/sync/pull')->assertOk()->assertJsonCount(0, 'data.customers')->assertJsonCount(0, 'data.stock_items');
        $this->postJson('/api/v1/sync/push', ['operations' => [
            ['type' => 'recovery', 'client_uuid' => 'r-9', 'data' => ['customer_id' => $f['customer'], 'amount' => 5, 'received_on' => '2026-12-04']],
        ]])->assertOk()->assertJsonPath('data.0.status', 'error');

        $this->feature($this->a, Features::OFFLINE_SYNC, false);
        $this->as($f['login']);
        $this->getJson('/api/v1/sync/pull')->assertForbidden();
        $this->postJson('/api/v1/sync/push', ['operations' => []])->assertForbidden();
    }
}
