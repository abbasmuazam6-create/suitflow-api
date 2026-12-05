<?php

namespace Tests\Feature\Api\V1;

use App\Models\Business;
use App\Models\Customer;
use App\Models\Product;
use App\Models\StockItem;
use App\Models\User;
use App\Services\StockService;
use App\Support\Access\RoleTemplates;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesBusinesses;
use Tests\TestCase;

class FieldModulesTest extends TestCase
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
    private function stock(Business $business, int $count): array
    {
        return app(TenantContext::class)->runAs($business, function () use ($count): array {
            $product = Product::query()->create(['name' => 'Two piece', 'selling_price' => 9000]);
            $items = [];

            for ($i = 0; $i < $count; $i++) {
                $items[] = app(StockService::class)->receive($product, 5000, 9000, [], 'purchase', null, null);
            }

            return $items;
        });
    }

    private function village(string $name = 'Chak 5'): int
    {
        return $this->postJson('/api/v1/villages', ['name' => $name])->assertCreated()->json('data.id');
    }

    public function test_villages_crud_and_tenancy(): void
    {
        $this->as($this->adminA);
        $id = $this->village();
        $this->putJson("/api/v1/villages/$id", ['name' => 'Chak 6'])->assertOk()->assertJsonPath('data.name', 'Chak 6');
        $this->getJson('/api/v1/villages?q=Chak')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/villages/$id")->assertOk();

        $this->as($this->adminB);
        $this->getJson("/api/v1/villages/$id")->assertNotFound();
        $this->putJson("/api/v1/villages/$id", ['name' => 'X'])->assertNotFound();
        $this->getJson('/api/v1/villages')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_villages_need_permission(): void
    {
        $this->as($this->userWithRole($this->a, RoleTemplates::PRODUCTION));
        $this->postJson('/api/v1/villages', ['name' => 'Nope'])->assertForbidden();
    }

    public function test_representative_with_villages_and_linked_login(): void
    {
        $this->as($this->adminA);
        $v1 = $this->village('One');
        $v2 = $this->village('Two');
        $login = $this->userWithRole($this->a, RoleTemplates::REPRESENTATIVE);

        $id = $this->postJson('/api/v1/representatives', [
            'name' => 'Ali', 'phone' => '0300 111 2222', 'user_id' => $login->id, 'village_ids' => [$v1, $v2], 'opening_balance' => 500,
        ])->assertCreated()->assertJsonCount(2, 'data.villages')->assertJsonPath('data.opening_balance', 500)->json('data.id');

        $this->putJson("/api/v1/representatives/$id", ['village_ids' => [$v2]])->assertOk()->assertJsonCount(1, 'data.villages');
        $this->getJson("/api/v1/representatives?village_id=$v2")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/representatives?village_id=$v1")->assertOk()->assertJsonCount(0, 'data');

        $this->postJson('/api/v1/representatives', ['name' => 'Dup', 'user_id' => $login->id])->assertUnprocessable()->assertJsonValidationErrors('user_id');

        $this->as($login);
        $this->getJson('/api/v1/representatives/me')->assertOk()->assertJsonPath('data.id', $id);
        $this->as($this->adminA);
        $this->getJson('/api/v1/representatives/me')->assertNotFound();
    }

    public function test_representative_cannot_use_another_business_user_or_village(): void
    {
        $this->as($this->adminB);
        $foreignVillage = $this->village('Theirs');
        $foreignUser = $this->userWithRole($this->b, RoleTemplates::REPRESENTATIVE);

        $this->as($this->adminA);
        $this->postJson('/api/v1/representatives', ['name' => 'Ali', 'village_ids' => [$foreignVillage]])
            ->assertUnprocessable()->assertJsonValidationErrors('village_ids.0');
        $this->postJson('/api/v1/representatives', ['name' => 'Ali', 'user_id' => $foreignUser->id])
            ->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $id = $this->postJson('/api/v1/representatives', ['name' => 'Ali'])->assertCreated()->json('data.id');

        $this->as($this->adminB);
        $this->getJson("/api/v1/representatives/$id")->assertNotFound();
        $this->getJson('/api/v1/representatives')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_customers_crud_and_tenancy(): void
    {
        $this->as($this->adminA);
        $village = $this->village();
        $id = $this->postJson('/api/v1/customers', [
            'name' => 'Bashir', 'phone' => '0301-5551234', 'village_id' => $village, 'credit_limit' => 20000,
        ])->assertCreated()->assertJsonPath('data.credit_limit', 20000)->assertJsonPath('data.phone', '03015551234')->json('data.id');
        $this->putJson("/api/v1/customers/$id", ['notes' => 'Pays late'])->assertOk()->assertJsonPath('data.notes', 'Pays late');
        $this->getJson("/api/v1/customers?village_id=$village")->assertOk()->assertJsonCount(1, 'data');

        $this->as($this->adminB);
        $this->getJson("/api/v1/customers/$id")->assertNotFound();
        $this->putJson("/api/v1/customers/$id", ['notes' => 'x'])->assertNotFound();
        $this->postJson('/api/v1/customers', ['name' => 'X', 'village_id' => $village])->assertUnprocessable()->assertJsonValidationErrors('village_id');
        $this->assertSame(0, app(TenantContext::class)->runAs($this->b, fn () => Customer::query()->count()));
    }

    public function test_linked_representative_sees_and_creates_only_own_customers(): void
    {
        $this->as($this->adminA);
        $login = $this->userWithRole($this->a, RoleTemplates::REPRESENTATIVE);
        $mine = $this->postJson('/api/v1/representatives', ['name' => 'Ali', 'user_id' => $login->id])->json('data.id');
        $other = $this->postJson('/api/v1/representatives', ['name' => 'Omar'])->json('data.id');
        $theirs = $this->postJson('/api/v1/customers', ['name' => 'Theirs', 'representative_id' => $other])->json('data.id');
        $this->postJson('/api/v1/customers', ['name' => 'Mine', 'representative_id' => $mine])->assertCreated();

        $this->as($login);
        $this->getJson('/api/v1/customers')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Mine');
        $this->getJson("/api/v1/customers/$theirs")->assertNotFound();
        $this->putJson("/api/v1/customers/$theirs", ['notes' => 'x'])->assertNotFound();
        $this->postJson('/api/v1/customers', ['name' => 'New', 'representative_id' => $other])
            ->assertCreated()->assertJsonPath('data.representative_id', $mine);
    }

    public function test_issue_and_return_stock_by_barcode(): void
    {
        $items = $this->stock($this->a, 3);
        $this->as($this->adminA);
        $rep = $this->postJson('/api/v1/representatives', ['name' => 'Ali'])->json('data.id');

        $id = $this->postJson('/api/v1/distributions', [
            'representative_id' => $rep, 'type' => 'issue', 'distributed_on' => '2026-12-03',
            'barcodes' => [$items[0]->barcode], 'stock_item_ids' => [$items[1]->id],
        ])->assertCreated()->assertJsonPath('data.items_count', 2)->assertJsonCount(2, 'data.items')->json('data.id');

        $this->getJson('/api/v1/stock-items?status=with_representative&representative_id='.$rep)->assertOk()->assertJsonCount(2, 'data');
        $this->getJson("/api/v1/distributions/$id")->assertOk()->assertJsonPath('data.type', 'issue');
        $this->getJson("/api/v1/distributions?representative_id=$rep&type=issue")->assertOk()->assertJsonCount(1, 'data');

        // already out, so it cannot be issued again
        $this->postJson('/api/v1/distributions', [
            'representative_id' => $rep, 'type' => 'issue', 'distributed_on' => '2026-12-03', 'barcodes' => [$items[0]->barcode],
        ])->assertUnprocessable()->assertJsonValidationErrors('items');

        $this->postJson('/api/v1/distributions', [
            'representative_id' => $rep, 'type' => 'return', 'distributed_on' => '2026-12-04', 'barcodes' => [$items[0]->barcode],
        ])->assertCreated();
        $this->getJson('/api/v1/stock-items?status=with_representative')->assertOk()->assertJsonCount(1, 'data');

        // not with this rep any more
        $this->postJson('/api/v1/distributions', [
            'representative_id' => $rep, 'type' => 'return', 'distributed_on' => '2026-12-04', 'barcodes' => [$items[0]->barcode],
        ])->assertUnprocessable();
        // nothing chosen / unknown barcode
        $this->postJson('/api/v1/distributions', ['representative_id' => $rep, 'type' => 'issue', 'distributed_on' => '2026-12-04'])
            ->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->postJson('/api/v1/distributions', [
            'representative_id' => $rep, 'type' => 'issue', 'distributed_on' => '2026-12-04', 'barcodes' => ['NOPE'],
        ])->assertUnprocessable()->assertJsonValidationErrors('items');
    }

    public function test_issue_and_take_back_by_product_and_quantity(): void
    {
        $this->stock($this->a, 4);
        $this->as($this->adminA);
        $rep = $this->postJson('/api/v1/representatives', ['name' => 'Ali'])->json('data.id');
        $product = $this->getJson('/api/v1/products')->json('data.0.id');

        $this->postJson('/api/v1/distributions', [
            'representative_id' => $rep, 'type' => 'issue', 'distributed_on' => '2026-12-03', 'lines' => [['product_id' => $product, 'quantity' => 3]],
        ])->assertCreated()->assertJsonPath('data.items_count', 3);
        $this->postJson('/api/v1/distributions', [
            'representative_id' => $rep, 'type' => 'issue', 'distributed_on' => '2026-12-03', 'lines' => [['product_id' => $product, 'quantity' => 2]],
        ])->assertUnprocessable()->assertJsonValidationErrors('lines');

        $this->postJson('/api/v1/distributions', [
            'representative_id' => $rep, 'type' => 'return', 'distributed_on' => '2026-12-04', 'lines' => [['product_id' => $product, 'quantity' => 2]],
        ])->assertCreated()->assertJsonPath('data.items_count', 2);
        $this->getJson('/api/v1/stock-items?status=with_representative')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/stock-items?status=in_warehouse')->assertJsonCount(3, 'data');
    }

    public function test_a_failed_issue_changes_nothing(): void
    {
        $items = $this->stock($this->a, 2);
        $this->as($this->adminA);
        $rep = $this->postJson('/api/v1/representatives', ['name' => 'Ali'])->json('data.id');

        $this->postJson('/api/v1/distributions', [
            'representative_id' => $rep, 'type' => 'issue', 'distributed_on' => '2026-12-03', 'barcodes' => [$items[0]->barcode, 'NOPE'],
        ])->assertUnprocessable();

        $this->getJson('/api/v1/stock-items?status=in_warehouse')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/distributions')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_distribution_is_tenant_safe_and_permissioned(): void
    {
        $itemsA = $this->stock($this->a, 1);
        $this->as($this->adminB);
        $repB = $this->postJson('/api/v1/representatives', ['name' => 'Beta rep'])->json('data.id');

        // business B cannot hand out business A's suit
        $this->postJson('/api/v1/distributions', [
            'representative_id' => $repB, 'type' => 'issue', 'distributed_on' => '2026-12-03', 'barcodes' => [$itemsA[0]->barcode],
        ])->assertUnprocessable();

        $this->as($this->adminA);
        $repA = $this->postJson('/api/v1/representatives', ['name' => 'Ali'])->json('data.id');
        $this->postJson('/api/v1/distributions', [
            'representative_id' => $repB, 'type' => 'issue', 'distributed_on' => '2026-12-03', 'barcodes' => [$itemsA[0]->barcode],
        ])->assertUnprocessable()->assertJsonValidationErrors('representative_id');
        $id = $this->postJson('/api/v1/distributions', [
            'representative_id' => $repA, 'type' => 'issue', 'distributed_on' => '2026-12-03', 'barcodes' => [$itemsA[0]->barcode],
        ])->assertCreated()->json('data.id');

        $this->as($this->adminB);
        $this->getJson("/api/v1/distributions/$id")->assertNotFound();
        $this->getJson('/api/v1/distributions')->assertOk()->assertJsonCount(0, 'data');

        $this->as($this->userWithRole($this->a, RoleTemplates::REPRESENTATIVE));
        $this->postJson('/api/v1/distributions', [
            'representative_id' => $repA, 'type' => 'issue', 'distributed_on' => '2026-12-03', 'barcodes' => ['X'],
        ])->assertForbidden();
        $this->getJson('/api/v1/distributions')->assertForbidden();
    }

    public function test_linked_representative_sees_only_own_stock(): void
    {
        $items = $this->stock($this->a, 3);
        $this->as($this->adminA);
        $login = $this->userWithRole($this->a, RoleTemplates::REPRESENTATIVE);
        $mine = $this->postJson('/api/v1/representatives', ['name' => 'Ali', 'user_id' => $login->id])->json('data.id');
        $other = $this->postJson('/api/v1/representatives', ['name' => 'Omar'])->json('data.id');

        foreach ([[$mine, $items[0]], [$other, $items[1]]] as [$rep, $item]) {
            $this->postJson('/api/v1/distributions', [
                'representative_id' => $rep, 'type' => 'issue', 'distributed_on' => '2026-12-03', 'barcodes' => [$item->barcode],
            ])->assertCreated();
        }

        $this->as($login);
        $this->getJson('/api/v1/stock-items')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.barcode', $items[0]->barcode);
        $this->getJson('/api/v1/stock-items/'.$items[1]->id)->assertNotFound();
        $this->getJson('/api/v1/stock-items/'.$items[2]->id)->assertNotFound();
        $this->getJson('/api/v1/stock-items/barcode/'.$items[1]->barcode)->assertNotFound();
        $this->getJson('/api/v1/stock-items/barcode/'.$items[0]->barcode)->assertOk();
    }
}
