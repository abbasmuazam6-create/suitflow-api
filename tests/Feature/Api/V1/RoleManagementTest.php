<?php

namespace Tests\Feature\Api\V1;

use App\Models\Business;
use App\Models\User;
use App\Support\Access\Permissions;
use App\Support\Access\RoleTemplates;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\Concerns\CreatesBusinesses;
use Tests\TestCase;

class RoleManagementTest extends TestCase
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
     * @return list<string>
     */
    private function rolesOf(User $user, Business $business): array
    {
        return app(TenantContext::class)->runAs(
            $business,
            fn () => User::query()->findOrFail($user->id)->getRoleNames()->sort()->values()->all(),
        );
    }

    // ---------------------------------------------------------------- listing

    public function test_admin_lists_only_the_roles_of_their_own_business(): void
    {
        Sanctum::actingAs($this->adminA);

        $response = $this->getJson('/api/v1/roles')
            ->assertOk()
            ->assertJsonCount(5, 'data');

        $businessIds = Role::query()
            ->whereIn('id', collect($response->json('data'))->pluck('id'))
            ->pluck('business_id')
            ->unique()
            ->values()
            ->all();

        $this->assertSame([$this->a->id], $businessIds);
    }

    public function test_the_permission_catalogue_is_listed_by_module(): void
    {
        Sanctum::actingAs($this->adminA);

        $this->getJson('/api/v1/permissions')
            ->assertOk()
            ->assertJsonPath('data.0.group', 'users')
            ->assertJsonPath('data.0.permissions', [Permissions::USERS_VIEW, Permissions::USERS_MANAGE]);
    }

    // -------------------------------------------------- isolation between businesses

    public function test_admin_cannot_view_update_or_delete_a_role_of_another_business(): void
    {
        $foreign = $this->templateRole($this->b, RoleTemplates::WAREHOUSE);

        Sanctum::actingAs($this->adminA);

        $this->getJson("/api/v1/roles/{$foreign->id}")->assertNotFound();
        $this->putJson("/api/v1/roles/{$foreign->id}", ['name' => 'Hacked'])->assertNotFound();
        $this->putJson("/api/v1/roles/{$foreign->id}", ['permissions' => []])->assertNotFound();
        $this->deleteJson("/api/v1/roles/{$foreign->id}")->assertNotFound();

        $foreign->refresh();
        $this->assertSame('Warehouse', $foreign->name);
        $this->assertNotEmpty($foreign->permissions);
    }

    public function test_admin_cannot_assign_a_role_of_another_business(): void
    {
        $user = $this->userWithRole($this->a, RoleTemplates::WAREHOUSE);
        $foreign = $this->templateRole($this->b, RoleTemplates::ACCOUNTANT);

        Sanctum::actingAs($this->adminA);

        $this->putJson("/api/v1/users/{$user->id}/roles", ['roles' => [$foreign->id]])
            ->assertStatus(422)
            ->assertJsonValidationErrors('roles.0');

        $this->assertSame(['Warehouse'], $this->rolesOf($user, $this->a));
    }

    public function test_admin_cannot_change_the_roles_of_a_user_of_another_business(): void
    {
        $foreignUser = $this->userWithRole($this->b, RoleTemplates::WAREHOUSE);
        $own = $this->templateRole($this->a, RoleTemplates::ACCOUNTANT);

        Sanctum::actingAs($this->adminA);

        $this->putJson("/api/v1/users/{$foreignUser->id}/roles", ['roles' => [$own->id]])->assertNotFound();

        $this->assertSame(['Warehouse'], $this->rolesOf($foreignUser, $this->b));
    }

    public function test_the_same_role_name_can_exist_in_two_businesses(): void
    {
        Sanctum::actingAs($this->adminA);
        $this->postJson('/api/v1/roles', ['name' => 'Supervisor'])->assertCreated();

        Sanctum::actingAs($this->adminB);
        $this->postJson('/api/v1/roles', ['name' => 'Supervisor'])->assertCreated();

        $this->assertSame(2, Role::query()->where('name', 'Supervisor')->count());
    }

    // ------------------------------------------------------------ role management

    public function test_admin_creates_a_role_with_permissions(): void
    {
        Sanctum::actingAs($this->adminA);

        $this->postJson('/api/v1/roles', [
            'name' => 'Supervisor',
            'permissions' => [Permissions::REPORTS_VIEW, Permissions::INVENTORY_VIEW],
        ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Supervisor')
            ->assertJsonPath('data.key', null)
            ->assertJsonPath('data.is_protected', false)
            ->assertJsonPath('data.permissions', [Permissions::INVENTORY_VIEW, Permissions::REPORTS_VIEW]);

        $this->assertDatabaseHas('roles', ['name' => 'Supervisor', 'business_id' => $this->a->id]);
    }

    public function test_a_role_name_must_be_unique_inside_the_business(): void
    {
        Sanctum::actingAs($this->adminA);

        $this->postJson('/api/v1/roles', ['name' => 'Warehouse'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('name');
    }

    public function test_unknown_permissions_are_rejected(): void
    {
        Sanctum::actingAs($this->adminA);

        $this->postJson('/api/v1/roles', ['name' => 'Odd', 'permissions' => ['nothing.here']])
            ->assertStatus(422)
            ->assertJsonValidationErrors('permissions.0');
    }

    public function test_admin_changes_the_permissions_of_a_role(): void
    {
        $warehouse = $this->templateRole($this->a, RoleTemplates::WAREHOUSE);

        Sanctum::actingAs($this->adminA);

        $this->putJson("/api/v1/roles/{$warehouse->id}", [
            'name' => 'Store Keeper',
            'permissions' => [Permissions::INVENTORY_VIEW],
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Store Keeper')
            ->assertJsonPath('data.key', RoleTemplates::WAREHOUSE)
            ->assertJsonPath('data.permissions', [Permissions::INVENTORY_VIEW]);

        $this->assertSame(
            [Permissions::INVENTORY_VIEW],
            $warehouse->fresh()->permissions->pluck('name')->all(),
        );
    }

    public function test_the_business_admin_role_keeps_every_permission_and_cannot_be_deleted(): void
    {
        $adminRole = $this->templateRole($this->a, RoleTemplates::BUSINESS_ADMIN);

        Sanctum::actingAs($this->adminA);

        $this->putJson("/api/v1/roles/{$adminRole->id}", ['permissions' => [Permissions::INVENTORY_VIEW]])
            ->assertStatus(422)
            ->assertJsonValidationErrors('permissions');

        $this->deleteJson("/api/v1/roles/{$adminRole->id}")
            ->assertStatus(422)
            ->assertJsonValidationErrors('role');

        $this->assertCount(count(Permissions::all()), $adminRole->fresh()->permissions);
    }

    public function test_a_role_that_is_still_assigned_cannot_be_deleted(): void
    {
        $this->userWithRole($this->a, RoleTemplates::WAREHOUSE);
        $warehouse = $this->templateRole($this->a, RoleTemplates::WAREHOUSE);

        Sanctum::actingAs($this->adminA);

        $this->deleteJson("/api/v1/roles/{$warehouse->id}")
            ->assertStatus(422)
            ->assertJsonValidationErrors('role');

        $this->assertDatabaseHas('roles', ['id' => $warehouse->id]);
    }

    public function test_an_unused_role_can_be_deleted(): void
    {
        Sanctum::actingAs($this->adminA);

        $id = $this->postJson('/api/v1/roles', ['name' => 'Temporary'])->json('data.id');

        $this->deleteJson("/api/v1/roles/{$id}")->assertNoContent();

        $this->assertDatabaseMissing('roles', ['id' => $id]);
    }

    // ------------------------------------------------------------------ assigning

    public function test_admin_assigns_roles_to_a_user_of_their_business(): void
    {
        $user = $this->userWithRole($this->a, RoleTemplates::WAREHOUSE);
        $accountant = $this->templateRole($this->a, RoleTemplates::ACCOUNTANT);
        $warehouse = $this->templateRole($this->a, RoleTemplates::WAREHOUSE);

        Sanctum::actingAs($this->adminA);

        $this->putJson("/api/v1/users/{$user->id}/roles", ['roles' => [$accountant->id, $warehouse->id]])
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);

        $this->assertSame(['Accountant', 'Warehouse'], $this->rolesOf($user, $this->a));

        $this->putJson("/api/v1/users/{$user->id}/roles", ['roles' => [$accountant->id]])->assertOk();

        $this->assertSame(['Accountant'], $this->rolesOf($user, $this->a));
    }

    // -------------------------------------------------------------- authorization

    public function test_a_user_without_the_permission_cannot_manage_roles(): void
    {
        $warehouseUser = $this->userWithRole($this->a, RoleTemplates::WAREHOUSE);
        $role = $this->templateRole($this->a, RoleTemplates::PRODUCTION);

        Sanctum::actingAs($warehouseUser);

        $this->getJson('/api/v1/roles')->assertForbidden();
        $this->getJson('/api/v1/permissions')->assertForbidden();
        $this->postJson('/api/v1/roles', ['name' => 'Sneaky'])->assertForbidden();
        $this->putJson("/api/v1/roles/{$role->id}", ['name' => 'Sneaky'])->assertForbidden();
        $this->deleteJson("/api/v1/roles/{$role->id}")->assertForbidden();
        $this->putJson("/api/v1/users/{$warehouseUser->id}/roles", ['roles' => [$role->id]])->assertForbidden();
    }

    public function test_the_role_routes_need_a_signed_in_business_user(): void
    {
        $this->getJson('/api/v1/roles')->assertUnauthorized();

        Sanctum::actingAs($this->superAdmin());

        // A super admin has no business, so the tenant middleware refuses.
        $this->getJson('/api/v1/roles')->assertForbidden();
    }

    // ------------------------------------------------------------ what the app sees

    public function test_me_returns_the_roles_and_permissions_of_the_user(): void
    {
        $user = $this->userWithRole($this->a, RoleTemplates::WAREHOUSE);

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.roles', ['Warehouse']);

        $this->assertContains(Permissions::INVENTORY_MANAGE, $response->json('data.permissions'));
        $this->assertNotContains(Permissions::ROLES_MANAGE, $response->json('data.permissions'));
    }

    public function test_login_returns_the_roles_of_the_user(): void
    {
        $this->userWithRole($this->a, RoleTemplates::ACCOUNTANT, ['email' => 'acc@example.com']);

        $this->postJson('/api/v1/auth/login', ['login' => 'acc@example.com', 'password' => 'secret-pass'])
            ->assertOk()
            ->assertJsonPath('user.roles', ['Accountant']);
    }
}
