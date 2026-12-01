<?php

namespace Tests\Feature\Api\V1;

use App\Enums\BusinessStatus;
use App\Models\Business;
use App\Models\User;
use App\Services\AccessProvisioner;
use App\Support\Access\Permissions;
use App\Support\Access\RoleTemplates;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Mockery\MockInterface;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\Concerns\CreatesBusinesses;
use Tests\TestCase;

class AdminBusinessTest extends TestCase
{
    use CreatesBusinesses, RefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_replace_recursive([
            'name' => 'Gamma Suits',
            'phone' => '+92 300 1234567',
            'address' => 'Main Bazaar, Multan',
            'admin' => [
                'name' => 'Gamma Owner',
                'email' => 'Owner@Gamma.test',
                'password' => 'secret-pass-1',
            ],
        ], $overrides);
    }

    /**
     * A fresh instance, so a relation cached on an earlier request (such as
     * the business of the user) cannot hide a status change.
     */
    private function fresh(User $user): User
    {
        return User::query()->findOrFail($user->id);
    }

    /**
     * @return list<string>
     */
    private function roleNamesIn(User $user, Business $business): array
    {
        return app(TenantContext::class)->runAs(
            $business,
            fn () => User::query()->findOrFail($user->id)->getRoleNames()->sort()->values()->all(),
        );
    }

    // ---------------------------------------------------------------- creating

    public function test_super_admin_creates_a_business_with_its_first_admin(): void
    {
        Sanctum::actingAs($this->superAdmin());

        $this->postJson('/api/v1/admin/businesses', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.name', 'Gamma Suits')
            ->assertJsonPath('data.slug', 'gamma-suits')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.manufacturing_enabled', true)
            ->assertJsonPath('data.users_count', 1)
            ->assertJsonPath('admin.name', 'Gamma Owner')
            ->assertJsonPath('admin.email', 'owner@gamma.test');

        $business = Business::query()->where('slug', 'gamma-suits')->firstOrFail();
        $admin = User::query()->where('email', 'owner@gamma.test')->firstOrFail();

        $this->assertSame((int) $business->id, (int) $admin->business_id);
        $this->assertFalse((bool) $admin->is_super_admin);
        $this->assertSame(['Business Admin'], $this->roleNamesIn($admin, $business));
        $this->assertSame(5, Role::query()->where('business_id', $business->id)->count());
    }

    public function test_the_new_admin_can_sign_in_and_holds_every_permission(): void
    {
        Sanctum::actingAs($this->superAdmin());
        $this->postJson('/api/v1/admin/businesses', $this->payload())->assertCreated();

        $response = $this->postJson('/api/v1/auth/login', [
            'login' => 'owner@gamma.test',
            'password' => 'secret-pass-1',
        ])
            ->assertOk()
            ->assertJsonPath('user.roles', ['Business Admin']);

        $this->assertEqualsCanonicalizing(Permissions::all(), $response->json('user.permissions'));
    }

    public function test_the_first_admin_can_use_a_phone_number_instead_of_an_email(): void
    {
        Sanctum::actingAs($this->superAdmin());

        $this->postJson('/api/v1/admin/businesses', $this->payload([
            'admin' => ['email' => null, 'phone' => '0300-7654321'],
        ]))
            ->assertCreated()
            ->assertJsonPath('admin.email', null)
            ->assertJsonPath('admin.phone', '03007654321');

        $this->postJson('/api/v1/auth/login', [
            'login' => '0300 7654321',
            'password' => 'secret-pass-1',
        ])->assertOk();
    }

    public function test_manufacturing_can_be_switched_off_when_the_business_is_created(): void
    {
        Sanctum::actingAs($this->superAdmin());

        $this->postJson('/api/v1/admin/businesses', $this->payload(['manufacturing_enabled' => false]))
            ->assertCreated()
            ->assertJsonPath('data.manufacturing_enabled', false);
    }

    public function test_businesses_with_the_same_name_get_different_slugs(): void
    {
        Sanctum::actingAs($this->superAdmin());

        $this->postJson('/api/v1/admin/businesses', $this->payload())->assertCreated();

        $this->postJson('/api/v1/admin/businesses', $this->payload([
            'admin' => ['email' => 'second@gamma.test'],
        ]))
            ->assertCreated()
            ->assertJsonPath('data.slug', 'gamma-suits-2');
    }

    public function test_a_name_without_latin_letters_still_gets_a_slug(): void
    {
        Sanctum::actingAs($this->superAdmin());

        $slug = $this->postJson('/api/v1/admin/businesses', $this->payload(['name' => '!!!']))
            ->assertCreated()
            ->json('data.slug');

        $this->assertSame('business', $slug);
    }

    public function test_a_business_with_a_name_in_urdu_can_be_created(): void
    {
        Sanctum::actingAs($this->superAdmin());

        $this->postJson('/api/v1/admin/businesses', $this->payload(['name' => 'سوٹ فلو ٹریڈرز']))
            ->assertCreated()
            ->assertJsonPath('data.name', 'سوٹ فلو ٹریڈرز');
    }

    // -------------------------------------------------------------- validation

    public function test_creating_needs_a_name_and_an_admin(): void
    {
        Sanctum::actingAs($this->superAdmin());

        $this->postJson('/api/v1/admin/businesses', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'admin']);

        $this->assertSame(0, Business::query()->count());
    }

    public function test_the_first_admin_needs_an_email_or_a_phone_number(): void
    {
        Sanctum::actingAs($this->superAdmin());

        $this->postJson('/api/v1/admin/businesses', $this->payload([
            'admin' => ['email' => null, 'phone' => null],
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['admin.email', 'admin.phone']);

        $this->assertSame(0, Business::query()->count());
    }

    public function test_the_first_admin_needs_a_strong_enough_password(): void
    {
        Sanctum::actingAs($this->superAdmin());

        $this->postJson('/api/v1/admin/businesses', $this->payload(['admin' => ['password' => 'short']]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('admin.password');
    }

    public function test_an_email_that_is_already_used_is_rejected_whatever_its_case(): void
    {
        $this->userWithRole($this->business('Alpha Suits'), RoleTemplates::WAREHOUSE, ['email' => 'taken@example.com']);

        Sanctum::actingAs($this->superAdmin());

        $this->postJson('/api/v1/admin/businesses', $this->payload(['admin' => ['email' => 'TAKEN@Example.com']]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('admin.email');

        $this->assertSame(1, Business::query()->count());
    }

    public function test_a_phone_number_that_is_already_used_is_rejected_in_any_format(): void
    {
        $this->userWithRole($this->business('Alpha Suits'), RoleTemplates::WAREHOUSE, ['phone' => '+92 300 111 2222']);

        Sanctum::actingAs($this->superAdmin());

        $this->postJson('/api/v1/admin/businesses', $this->payload([
            'admin' => ['email' => null, 'phone' => '+92-300-111-2222'],
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('admin.phone');
    }

    public function test_nothing_is_left_behind_when_creating_fails_half_way(): void
    {
        $this->mock(AccessProvisioner::class, function (MockInterface $mock): void {
            $mock->shouldReceive('provisionRoles')->once()->andThrow(new RuntimeException('boom'));
        });

        Sanctum::actingAs($this->superAdmin());

        $this->postJson('/api/v1/admin/businesses', $this->payload())->assertStatus(500);

        $this->assertSame(0, Business::query()->count());
        $this->assertSame(1, User::query()->count());
        $this->assertSame(0, Role::query()->count());
    }

    // ----------------------------------------------------------- list and show

    public function test_businesses_are_listed_with_filters(): void
    {
        $alpha = $this->business('Alpha Suits');
        $this->business('Beta Suits');
        $gamma = $this->business('Gamma Textiles');
        $gamma->update(['status' => BusinessStatus::Suspended]);
        $this->userWithRole($alpha, RoleTemplates::WAREHOUSE);

        Sanctum::actingAs($this->superAdmin());

        $this->getJson('/api/v1/admin/businesses')
            ->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.name', 'Alpha Suits')
            ->assertJsonPath('data.0.users_count', 1);

        $this->getJson('/api/v1/admin/businesses?status=suspended')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Gamma Textiles');

        $this->getJson('/api/v1/admin/businesses?q=suits')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->getJson('/api/v1/admin/businesses?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3);
    }

    public function test_the_list_rejects_an_unknown_status(): void
    {
        Sanctum::actingAs($this->superAdmin());

        $this->getJson('/api/v1/admin/businesses?status=deleted')
            ->assertStatus(422)
            ->assertJsonValidationErrors('status');
    }

    public function test_one_business_can_be_shown(): void
    {
        $alpha = $this->business('Alpha Suits');
        $this->userWithRole($alpha, RoleTemplates::BUSINESS_ADMIN);

        Sanctum::actingAs($this->superAdmin());

        $this->getJson("/api/v1/admin/businesses/{$alpha->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $alpha->id)
            ->assertJsonPath('data.slug', 'alpha-suits')
            ->assertJsonPath('data.users_count', 1);

        $this->getJson('/api/v1/admin/businesses/999999')->assertNotFound();
    }

    // ------------------------------------------------------------------ update

    public function test_a_business_can_be_updated_without_losing_other_settings(): void
    {
        $alpha = $this->business('Alpha Suits');
        $alpha->update(['settings' => ['currency' => 'PKR']]);

        Sanctum::actingAs($this->superAdmin());

        $this->putJson("/api/v1/admin/businesses/{$alpha->id}", [
            'name' => 'Alpha Textiles',
            'phone' => '+92 61 1112233',
            'manufacturing_enabled' => false,
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Alpha Textiles')
            ->assertJsonPath('data.slug', 'alpha-suits')
            ->assertJsonPath('data.manufacturing_enabled', false);

        $this->assertEquals(
            ['currency' => 'PKR', 'manufacturing_enabled' => false],
            $alpha->fresh()->settings,
        );
    }

    public function test_updating_cannot_change_the_status_or_the_slug(): void
    {
        $alpha = $this->business('Alpha Suits');

        Sanctum::actingAs($this->superAdmin());

        $this->putJson("/api/v1/admin/businesses/{$alpha->id}", [
            'name' => 'Alpha Suits',
            'status' => 'suspended',
            'slug' => 'taken-over',
        ])->assertOk();

        $alpha->refresh();
        $this->assertSame(BusinessStatus::Active, $alpha->status);
        $this->assertSame('alpha-suits', $alpha->slug);
    }

    public function test_updating_rejects_an_empty_name(): void
    {
        $alpha = $this->business('Alpha Suits');

        Sanctum::actingAs($this->superAdmin());

        $this->putJson("/api/v1/admin/businesses/{$alpha->id}", ['name' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors('name');
    }

    // ------------------------------------------------------ suspend and activate

    public function test_suspending_a_business_blocks_its_users_and_activating_restores_them(): void
    {
        $alpha = $this->business('Alpha Suits');
        $admin = $this->userWithRole($alpha, RoleTemplates::BUSINESS_ADMIN, ['email' => 'boss@alpha.test']);
        $root = $this->superAdmin();

        Sanctum::actingAs($this->fresh($admin));
        $this->getJson('/api/v1/roles')->assertOk();

        Sanctum::actingAs($root);
        $this->postJson("/api/v1/admin/businesses/{$alpha->id}/suspend")
            ->assertOk()
            ->assertJsonPath('data.status', 'suspended');

        // A token the user already holds is refused...
        Sanctum::actingAs($this->fresh($admin));
        $this->getJson('/api/v1/roles')->assertForbidden();

        // ...and so is a new sign-in.
        $this->postJson('/api/v1/auth/login', ['login' => 'boss@alpha.test', 'password' => 'secret-pass'])
            ->assertForbidden();

        Sanctum::actingAs($root);
        $this->postJson("/api/v1/admin/businesses/{$alpha->id}/activate")
            ->assertOk()
            ->assertJsonPath('data.status', 'active');

        Sanctum::actingAs($this->fresh($admin));
        $this->getJson('/api/v1/roles')->assertOk();
    }

    public function test_suspending_and_activating_twice_is_harmless_and_keeps_the_data(): void
    {
        $alpha = $this->business('Alpha Suits');
        $this->userWithRole($alpha, RoleTemplates::BUSINESS_ADMIN);

        Sanctum::actingAs($this->superAdmin());

        $this->postJson("/api/v1/admin/businesses/{$alpha->id}/suspend")->assertOk();
        $this->postJson("/api/v1/admin/businesses/{$alpha->id}/suspend")
            ->assertOk()
            ->assertJsonPath('data.status', 'suspended')
            ->assertJsonPath('data.users_count', 1);

        $this->postJson("/api/v1/admin/businesses/{$alpha->id}/activate")->assertOk();
        $this->postJson("/api/v1/admin/businesses/{$alpha->id}/activate")
            ->assertOk()
            ->assertJsonPath('data.status', 'active');

        $this->assertSame(5, Role::query()->where('business_id', $alpha->id)->count());
    }

    public function test_suspending_an_unknown_business_is_a_404(): void
    {
        Sanctum::actingAs($this->superAdmin());

        $this->postJson('/api/v1/admin/businesses/999999/suspend')->assertNotFound();
        $this->postJson('/api/v1/admin/businesses/999999/activate')->assertNotFound();
    }

    // ---------------------------------------------------------- access control

    public function test_business_users_cannot_call_the_admin_routes(): void
    {
        $alpha = $this->business('Alpha Suits');
        $beta = $this->business('Beta Suits');
        $businessAdmin = $this->userWithRole($alpha, RoleTemplates::BUSINESS_ADMIN);
        $warehouse = $this->userWithRole($alpha, RoleTemplates::WAREHOUSE);

        $calls = [
            ['GET', '/api/v1/admin/businesses'],
            ['POST', '/api/v1/admin/businesses'],
            ['GET', "/api/v1/admin/businesses/{$beta->id}"],
            ['PUT', "/api/v1/admin/businesses/{$beta->id}"],
            ['POST', "/api/v1/admin/businesses/{$beta->id}/suspend"],
            ['POST', "/api/v1/admin/businesses/{$beta->id}/activate"],
        ];

        foreach ([$businessAdmin, $warehouse] as $user) {
            foreach ($calls as [$method, $uri]) {
                Sanctum::actingAs($this->fresh($user));

                $this->json($method, $uri, $this->payload())->assertForbidden();
            }
        }

        $this->assertSame(BusinessStatus::Active, $beta->fresh()->status);
        $this->assertSame('Beta Suits', $beta->fresh()->name);
        $this->assertSame(2, Business::query()->count());
    }

    public function test_the_admin_routes_need_a_signed_in_user(): void
    {
        $alpha = $this->business('Alpha Suits');

        $this->getJson('/api/v1/admin/businesses')->assertUnauthorized();
        $this->postJson('/api/v1/admin/businesses', $this->payload())->assertUnauthorized();
        $this->postJson("/api/v1/admin/businesses/{$alpha->id}/suspend")->assertUnauthorized();
    }

    public function test_a_disabled_super_admin_is_refused(): void
    {
        $root = $this->superAdmin();
        $root->forceFill(['is_active' => false])->save();

        Sanctum::actingAs($this->fresh($root));

        $this->getJson('/api/v1/admin/businesses')->assertForbidden();
    }

    // ----------------------------------------------------------------- tenancy

    public function test_a_new_business_starts_with_fresh_data_and_never_sees_another_business(): void
    {
        Sanctum::actingAs($this->superAdmin());

        $gammaId = $this->postJson('/api/v1/admin/businesses', $this->payload())->assertCreated()->json('data.id');
        $deltaId = $this->postJson('/api/v1/admin/businesses', $this->payload([
            'name' => 'Delta Suits',
            'admin' => ['email' => 'owner@delta.test'],
        ]))->assertCreated()->json('data.id');

        // Fresh data: one user and the five template roles, nothing else.
        $this->assertSame(1, User::query()->forBusiness($gammaId)->count());
        $this->assertSame(5, Role::query()->where('business_id', $gammaId)->count());

        $gammaAdmin = User::query()->where('email', 'owner@gamma.test')->firstOrFail();
        $deltaRole = Role::query()->where('business_id', $deltaId)->where('key', RoleTemplates::WAREHOUSE)->firstOrFail();

        Sanctum::actingAs($this->fresh($gammaAdmin));

        $response = $this->getJson('/api/v1/roles')->assertOk()->assertJsonCount(5, 'data');

        $this->assertSame(
            [(int) $gammaId],
            Role::query()
                ->whereIn('id', collect($response->json('data'))->pluck('id'))
                ->pluck('business_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all(),
        );

        $this->getJson("/api/v1/roles/{$deltaRole->id}")->assertNotFound();
        $this->putJson("/api/v1/roles/{$deltaRole->id}", ['name' => 'Hacked'])->assertNotFound();
    }

    public function test_the_admin_of_one_new_business_cannot_use_the_admin_routes_to_reach_another(): void
    {
        Sanctum::actingAs($this->superAdmin());

        $this->postJson('/api/v1/admin/businesses', $this->payload())->assertCreated();
        $deltaId = $this->postJson('/api/v1/admin/businesses', $this->payload([
            'name' => 'Delta Suits',
            'admin' => ['email' => 'owner@delta.test'],
        ]))->assertCreated()->json('data.id');

        $gammaAdmin = User::query()->where('email', 'owner@gamma.test')->firstOrFail();

        Sanctum::actingAs($this->fresh($gammaAdmin));

        $this->postJson("/api/v1/admin/businesses/{$deltaId}/suspend")->assertForbidden();
        $this->assertSame(BusinessStatus::Active, Business::query()->findOrFail($deltaId)->status);
    }
}
