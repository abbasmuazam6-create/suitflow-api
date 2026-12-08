<?php

namespace Tests\Feature\Api\V1;

use App\Models\Business;
use App\Models\User;
use App\Support\Access\RoleTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesBusinesses;
use Tests\TestCase;

class DeleteTest extends TestCase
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

    public function test_simple_records_can_be_edited_and_deleted(): void
    {
        $this->as($this->adminA);

        $rule = $this->postJson('/api/v1/commission-rules', ['name' => '5%', 'type' => 'percent', 'value' => 500, 'basis' => 'on_sale'])->assertCreated()->json('data.id');
        $this->putJson("/api/v1/commission-rules/$rule", ['name' => '6%'])->assertOk()->assertJsonPath('data.name', '6%');
        $this->deleteJson("/api/v1/commission-rules/$rule")->assertNoContent();
        $this->getJson("/api/v1/commission-rules/$rule")->assertNotFound();

        foreach ([
            'expenses' => ['expense_date' => '2026-12-01', 'category' => 'Rent', 'amount' => 100],
            'suppliers' => ['name' => 'Mill'],
            'fabrics' => ['name' => 'Cotton'],
            'products' => ['name' => 'Two piece'],
            'villages' => ['name' => 'Chak 5'],
            'customers' => ['name' => 'Bashir'],
            'representatives' => ['name' => 'Ali'],
        ] as $path => $body) {
            $id = $this->postJson("/api/v1/$path", $body)->assertCreated()->json('data.id');
            $this->deleteJson("/api/v1/$path/$id")->assertNoContent();
            $this->getJson("/api/v1/$path/$id")->assertNotFound();
        }
    }

    public function test_a_record_that_is_in_use_cannot_be_deleted(): void
    {
        $this->as($this->adminA);

        $rule = $this->postJson('/api/v1/commission-rules', ['name' => '5%', 'type' => 'percent', 'value' => 500, 'basis' => 'on_sale'])->json('data.id');
        $rep = $this->postJson('/api/v1/representatives', ['name' => 'Ali', 'commission_rule_id' => $rule])->assertCreated()->json('data.id');
        $village = $this->postJson('/api/v1/villages', ['name' => 'Chak 5'])->json('data.id');
        $customer = $this->postJson('/api/v1/customers', ['name' => 'Bashir', 'village_id' => $village, 'representative_id' => $rep])->assertCreated()->json('data.id');

        $this->deleteJson("/api/v1/commission-rules/$rule")->assertUnprocessable()->assertJsonValidationErrors('id');
        $this->deleteJson("/api/v1/villages/$village")->assertUnprocessable();
        $this->deleteJson("/api/v1/representatives/$rep")->assertUnprocessable();

        $this->deleteJson("/api/v1/customers/$customer")->assertNoContent();
        $this->deleteJson("/api/v1/villages/$village")->assertNoContent();
        $this->deleteJson("/api/v1/representatives/$rep")->assertNoContent();
        $this->deleteJson("/api/v1/commission-rules/$rule")->assertNoContent();
    }

    public function test_recoveries_and_settlements_can_be_edited_and_deleted(): void
    {
        $this->as($this->adminA);
        $rep = $this->postJson('/api/v1/representatives', ['name' => 'Ali'])->json('data.id');
        $customer = $this->postJson('/api/v1/customers', ['name' => 'Bashir', 'opening_balance' => 1000])->json('data.id');

        $recovery = $this->postJson('/api/v1/recoveries', ['customer_id' => $customer, 'amount' => 400, 'received_on' => '2026-12-05'])->assertCreated()->json('data.id');
        $this->putJson("/api/v1/recoveries/$recovery", ['amount' => 900, 'note' => 'fixed'])->assertOk()->assertJsonPath('data.amount', 900);
        $this->getJson("/api/v1/customers/$customer")->assertJsonPath('data.balance', 100);
        $this->putJson("/api/v1/recoveries/$recovery", ['amount' => 1001])->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->deleteJson("/api/v1/recoveries/$recovery")->assertNoContent();
        $this->getJson("/api/v1/customers/$customer")->assertJsonPath('data.balance', 1000);

        $settlement = $this->postJson('/api/v1/settlements', ['representative_id' => $rep, 'settled_on' => '2026-12-06', 'cash_received' => 500])->assertCreated()->json('data.id');
        $this->putJson("/api/v1/settlements/$settlement", ['cash_received' => 700, 'commission_paid' => 50])->assertOk()
            ->assertJsonPath('data.cash_received', 700)->assertJsonPath('data.commission_paid', 50);
        $this->putJson("/api/v1/settlements/$settlement", ['cash_received' => 0, 'commission_paid' => 0])->assertUnprocessable();
        $this->deleteJson("/api/v1/settlements/$settlement")->assertNoContent();
        $this->getJson("/api/v1/settlements/$settlement")->assertNotFound();
    }

    public function test_only_people_who_manage_the_records_can_delete_them(): void
    {
        $this->as($this->adminA);
        $rule = $this->postJson('/api/v1/commission-rules', ['name' => '5%', 'type' => 'percent', 'value' => 500, 'basis' => 'on_sale'])->json('data.id');

        $this->as($this->userWithRole($this->a, RoleTemplates::PRODUCTION));
        $this->deleteJson("/api/v1/commission-rules/$rule")->assertForbidden();
    }

    public function test_another_business_cannot_delete_a_record(): void
    {
        $this->as($this->adminA);
        $rule = $this->postJson('/api/v1/commission-rules', ['name' => '5%', 'type' => 'percent', 'value' => 500, 'basis' => 'on_sale'])->json('data.id');
        $expense = $this->postJson('/api/v1/expenses', ['expense_date' => '2026-12-01', 'category' => 'Rent', 'amount' => 100])->json('data.id');

        $this->as($this->adminB);
        $this->deleteJson("/api/v1/commission-rules/$rule")->assertNotFound();
        $this->deleteJson("/api/v1/expenses/$expense")->assertNotFound();

        $this->as($this->adminA);
        $this->getJson("/api/v1/commission-rules/$rule")->assertOk();
    }
}
