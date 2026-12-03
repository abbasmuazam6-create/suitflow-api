<?php

namespace Tests\Feature\Api\V1;

use App\Models\Business;
use App\Models\ProductionStage;
use App\Models\StockItem;
use App\Models\User;
use App\Services\ProductionStageService;
use App\Support\Access\RoleTemplates;
use App\Support\Features;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesBusinesses;
use Tests\TestCase;

class ManufacturingTest extends TestCase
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

        app(ProductionStageService::class)->seedDefaults($this->a);
        app(ProductionStageService::class)->seedDefaults($this->b);
    }

    /**
     * @return array<string, int>
     */
    private function stageIds(): array
    {
        $this->as($this->adminA);

        return collect($this->getJson('/api/v1/production/stages')->assertOk()->json('data'))
            ->pluck('id', 'name')->all();
    }

    /**
     * A product and a fabric with 20 m in stock at 100 a metre.
     *
     * @return array{product: int, fabric: int}
     */
    private function setUpMaterials(): array
    {
        $this->as($this->adminA);
        $product = $this->postJson('/api/v1/products', ['name' => 'Two piece', 'selling_price' => 9000])->json('data.id');
        $fabric = $this->postJson('/api/v1/fabrics', ['name' => 'Cotton'])->json('data.id');
        $supplier = $this->postJson('/api/v1/suppliers', ['name' => 'Noor'])->json('data.id');
        $this->postJson('/api/v1/purchases', [
            'supplier_id' => $supplier, 'kind' => 'fabric', 'purchased_on' => '2026-12-01', 'paid' => 2000,
            'items' => [['fabric_id' => $fabric, 'quantity' => 20, 'unit_cost' => 100]],
        ])->assertCreated();

        return ['product' => $product, 'fabric' => $fabric];
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function batch(array $m, int $planned = 10, array $extra = []): array
    {
        return $this->postJson('/api/v1/production/batches', array_merge([
            'product_id' => $m['product'], 'planned_quantity' => $planned, 'started_on' => '2026-12-02',
            'fabrics' => [['fabric_id' => $m['fabric'], 'quantity' => 5]],
        ], $extra))->assertCreated()->json('data');
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function work(int $batch, int $stage, int $in, int $out, int $rejected = 0, int $cost = 0, array $extra = [])
    {
        return $this->postJson("/api/v1/production/batches/$batch/stages", array_merge([
            'production_stage_id' => $stage, 'quantity_in' => $in, 'quantity_out' => $out,
            'rejected' => $rejected, 'cost' => $cost, 'done_on' => '2026-12-03',
        ], $extra));
    }

    public function test_a_new_business_starts_with_the_usual_stages(): void
    {
        $this->as($this->superAdmin());
        $id = $this->postJson('/api/v1/admin/businesses', [
            'name' => 'Gamma Suits',
            'admin' => ['name' => 'Owner', 'email' => 'owner@gamma.test', 'password' => 'secret-pass'],
        ])->assertCreated()->json('data.id');

        $names = ProductionStage::query()->withoutGlobalScopes()->where('business_id', $id)->orderBy('position')->pluck('name')->all();

        $this->assertSame(['Cutting', 'Embroidery', 'Finishing', 'Quality check'], $names);
    }

    public function test_stages_are_set_up_by_each_business(): void
    {
        $this->as($this->adminA);

        $this->getJson('/api/v1/production/stages')->assertOk()
            ->assertJsonPath('data.0.name', 'Cutting')->assertJsonPath('data.3.is_quality_check', true);

        $id = $this->postJson('/api/v1/production/stages', ['name' => 'Pressing', 'position' => 35])
            ->assertCreated()->assertJsonPath('data.is_quality_check', false)->json('data.id');
        $this->putJson("/api/v1/production/stages/$id", ['name' => 'Steam pressing', 'is_active' => false])
            ->assertOk()->assertJsonPath('data.name', 'Steam pressing')->assertJsonPath('data.is_active', false);

        $this->getJson('/api/v1/production/stages?is_active=1')->assertOk()->assertJsonCount(4, 'data');

        $this->as($this->adminB);
        $this->getJson('/api/v1/production/stages')->assertOk()->assertJsonCount(4, 'data');
        $this->putJson("/api/v1/production/stages/$id", ['name' => 'Hacked'])->assertNotFound();
    }

    public function test_only_people_who_may_configure_can_change_stages(): void
    {
        $maker = $this->userWithRole($this->a, RoleTemplates::PRODUCTION);

        $this->as($maker);
        $this->getJson('/api/v1/production/stages')->assertOk();
        $this->postJson('/api/v1/production/stages', ['name' => 'Pressing'])->assertForbidden();
    }

    public function test_a_batch_takes_fabric_works_through_stages_and_becomes_stock(): void
    {
        $m = $this->setUpMaterials();
        $s = $this->stageIds();

        $batch = $this->batch($m);
        $this->assertSame('B-0001', $batch['code']);
        $this->assertSame(500, $batch['fabric_cost']);
        $this->getJson('/api/v1/fabrics/'.$m['fabric'])->assertJsonPath('data.quantity', '15');

        $id = $batch['id'];
        $this->work($id, $s['Cutting'], 10, 10, 0, 100)->assertOk();
        $this->work($id, $s['Embroidery'], 10, 9, 1, 900)->assertOk();
        $this->work($id, $s['Finishing'], 9, 9, 0, 450)->assertOk();
        $this->work($id, $s['Quality check'], 9, 8, 1, 400, ['worker_name' => 'Hamid'])
            ->assertOk()
            ->assertJsonPath('data.labour_cost', 1850)
            ->assertJsonPath('data.total_cost', 2350)
            ->assertJsonCount(4, 'data.stage_entries');

        $this->postJson("/api/v1/production/batches/$id/complete", ['size' => 'L'])
            ->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.good_quantity', 8);

        $items = StockItem::query()->withoutGlobalScopes()->get();
        $this->assertCount(8, $items);
        $this->assertSame(['production'], $items->pluck('source')->unique()->values()->all());
        $this->assertSame([294], $items->pluck('cost_price')->unique()->values()->all());
        $this->assertSame([9000], $items->pluck('selling_price')->unique()->values()->all());
        $this->assertSame([StockItem::IN_WAREHOUSE], $items->pluck('status')->unique()->values()->all());
        $this->assertSame(['SF000001', 'SF000008'], [$items->first()->barcode, $items->last()->barcode]);
    }

    public function test_pieces_cannot_skip_ahead_of_the_stage_before(): void
    {
        $m = $this->setUpMaterials();
        $s = $this->stageIds();
        $id = $this->batch($m)['id'];

        $this->work($id, $s['Embroidery'], 5, 5)->assertUnprocessable()->assertJsonValidationErrors('quantity_in');
        $this->work($id, $s['Cutting'], 11, 11)->assertUnprocessable()->assertJsonValidationErrors('quantity_in');
        $this->work($id, $s['Cutting'], 10, 9, 0)->assertUnprocessable()->assertJsonValidationErrors('quantity_out');
        $this->work($id, $s['Cutting'], 6, 6)->assertOk();
        $this->work($id, $s['Cutting'], 5, 5)->assertUnprocessable();
        $this->work($id, $s['Embroidery'], 6, 6)->assertOk();
        $this->work($id, $s['Embroidery'], 1, 1)->assertUnprocessable();
    }

    public function test_rejects_need_the_quality_check_option(): void
    {
        $m = $this->setUpMaterials();
        $s = $this->stageIds();
        $id = $this->batch($m)['id'];

        $this->feature($this->a, Features::QUALITY_CHECK, false);
        $this->as($this->adminA);

        $this->work($id, $s['Cutting'], 10, 9, 1)->assertForbidden();
        $this->work($id, $s['Cutting'], 10, 10)->assertOk();
    }

    public function test_a_batch_can_finish_with_fewer_good_pieces_but_not_more(): void
    {
        $m = $this->setUpMaterials();
        $s = $this->stageIds();
        $id = $this->batch($m)['id'];
        $this->work($id, $s['Cutting'], 10, 10)->assertOk();

        $this->postJson("/api/v1/production/batches/$id/complete", ['good_quantity' => 11])
            ->assertUnprocessable()->assertJsonValidationErrors('good_quantity');
        $this->postJson("/api/v1/production/batches/$id/complete", ['good_quantity' => 3, 'barcodes' => ['A', 'B']])
            ->assertUnprocessable()->assertJsonValidationErrors('barcodes');
        $this->postJson("/api/v1/production/batches/$id/complete", ['good_quantity' => 2, 'barcodes' => ['A-1', 'A-2'], 'selling_price' => 8000])
            ->assertOk()->assertJsonPath('data.good_quantity', 2);

        $this->assertSame(['A-1', 'A-2'], StockItem::query()->withoutGlobalScopes()->orderBy('id')->pluck('barcode')->all());
        $this->work($id, $s['Embroidery'], 2, 2)->assertUnprocessable();
        $this->postJson("/api/v1/production/batches/$id/complete")->assertUnprocessable();
    }

    public function test_a_batch_without_work_can_be_cancelled_and_returns_its_fabric(): void
    {
        $m = $this->setUpMaterials();
        $id = $this->batch($m)['id'];

        $this->postJson("/api/v1/production/batches/$id/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->getJson('/api/v1/fabrics/'.$m['fabric'])->assertJsonPath('data.quantity', '20');
    }

    public function test_a_batch_with_work_cannot_be_cancelled(): void
    {
        $m = $this->setUpMaterials();
        $s = $this->stageIds();
        $id = $this->batch($m)['id'];
        $this->work($id, $s['Cutting'], 10, 10)->assertOk();

        $this->postJson("/api/v1/production/batches/$id/cancel")->assertUnprocessable();
    }

    public function test_more_fabric_can_be_issued_but_not_more_than_is_in_stock(): void
    {
        $m = $this->setUpMaterials();
        $id = $this->batch($m)['id'];

        $this->postJson("/api/v1/production/batches/$id/fabric", ['fabric_id' => $m['fabric'], 'quantity' => '2.5'])
            ->assertOk()->assertJsonPath('data.fabric_cost', 750);
        $this->postJson("/api/v1/production/batches/$id/fabric", ['fabric_id' => $m['fabric'], 'quantity' => 100])
            ->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->getJson('/api/v1/fabrics/'.$m['fabric'])->assertJsonPath('data.quantity', '12.5');
    }

    public function test_batches_are_listed_with_costs_and_filters(): void
    {
        $m = $this->setUpMaterials();
        $first = $this->batch($m);
        $second = $this->batch($m, 4, ['fabrics' => []]);
        $this->postJson('/api/v1/production/batches/'.$second['id'].'/cancel')->assertOk();

        $this->getJson('/api/v1/production/batches')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.1.fabric_cost', 500);
        $this->getJson('/api/v1/production/batches?status=cancelled')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/production/batches/'.$first['id'])->assertOk()
            ->assertJsonPath('data.fabric_issues.0.fabric.name', 'Cotton')
            ->assertJsonPath('data.product.name', 'Two piece');
    }

    public function test_another_business_cannot_see_or_use_these_records(): void
    {
        $m = $this->setUpMaterials();
        $s = $this->stageIds();
        $id = $this->batch($m)['id'];

        $this->as($this->adminB);
        $this->getJson("/api/v1/production/batches/$id")->assertNotFound();
        $this->postJson("/api/v1/production/batches/$id/cancel")->assertNotFound();
        $this->getJson('/api/v1/production/batches')->assertOk()->assertJsonCount(0, 'data');

        $this->postJson('/api/v1/production/batches', [
            'product_id' => $m['product'], 'planned_quantity' => 1, 'started_on' => '2026-12-02',
        ])->assertUnprocessable()->assertJsonValidationErrors('product_id');

        $product = $this->postJson('/api/v1/products', ['name' => 'Beta suit'])->json('data.id');
        $batchB = $this->postJson('/api/v1/production/batches', [
            'product_id' => $product, 'planned_quantity' => 3, 'started_on' => '2026-12-02',
        ])->assertCreated()->assertJsonPath('data.code', 'B-0001')->json('data.id');

        $this->work($batchB, $s['Cutting'], 3, 3)->assertUnprocessable()->assertJsonValidationErrors('production_stage_id');
        $this->postJson("/api/v1/production/batches/$batchB/fabric", ['fabric_id' => $m['fabric'], 'quantity' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('fabric_id');
    }

    public function test_manufacturing_can_be_switched_off(): void
    {
        $this->feature($this->a, Features::MANUFACTURING, false);
        $this->as($this->adminA);

        $this->getJson('/api/v1/production/batches')->assertForbidden();
        $this->getJson('/api/v1/production/stages')->assertForbidden();
        $this->postJson('/api/v1/production/batches', [])->assertForbidden();
    }

    public function test_the_production_role_works_batches_but_an_accountant_cannot(): void
    {
        $m = $this->setUpMaterials();
        $maker = $this->userWithRole($this->a, RoleTemplates::PRODUCTION);
        $accountant = $this->userWithRole($this->a, RoleTemplates::ACCOUNTANT);

        $this->as($maker);
        $this->batch($m);

        $this->as($accountant);
        $this->postJson('/api/v1/production/batches', [])->assertForbidden();
        $this->getJson('/api/v1/production/batches')->assertForbidden();
    }
}
