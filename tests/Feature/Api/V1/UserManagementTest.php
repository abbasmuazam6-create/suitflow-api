<?php

namespace Tests\Feature\Api\V1;

use App\Models\Business;
use App\Models\User;
use App\Services\RoleService;
use App\Support\Access\Permissions;
use App\Support\Access\RoleTemplates;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesBusinesses;
use Tests\TestCase;

class UserManagementTest extends TestCase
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
        $this->adminA = $this->userWithRole($this->a, RoleTemplates::BUSINESS_ADMIN, ['name' => 'Admin Alpha']);
        $this->adminB = $this->userWithRole($this->b, RoleTemplates::BUSINESS_ADMIN, ['name' => 'Admin Beta']);
    }

    /**
     * A fresh instance, so relations cached by an earlier request (the user's
     * business, roles) cannot hide a change.
     */
    private function fresh(User $user): User
    {
        return User::query()->findOrFail($user->id);
    }

    /**
     * A user whose only role is a custom one with exactly these permissions.
     *
     * @param  list<string>  $permissions
     */
    private function userWithPermissions(Business $business, array $permissions): User
    {
        $role = app(RoleService::class)->create($business->id, 'Custom '.Str::random(4), $permissions);

        $user = new User([
            'name' => 'Custom User',
            'email' => Str::lower(Str::random(10)).'@example.com',
            'password' => 'secret-pass',
        ]);
        $user->business_id = $business->id;
        $user->save();

        app(TenantContext::class)->runAs($business, fn () => $user->assignRole($role));

        return $this->fresh($user);
    }

    /**
     * @return list<string>
     */
    private function roleNamesOf(User $user, Business $business): array
    {
        return app(TenantContext::class)->runAs(
            $business,
            fn () => User::query()->findOrFail($user->id)->getRoleNames()->sort()->values()->all(),
        );
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_replace([
            'name' => 'New Person',
            'email' => 'New.Person@Alpha.test',
            'password' => 'secret-pass-1',
        ], $overrides);
    }

    // ----------------------------------------------------------------- listing

    public function test_admin_lists_only_the_users_of_their_own_business(): void
    {
        $warehouseA = $this->userWithRole($this->a, RoleTemplates::WAREHOUSE);
        $warehouseB = $this->userWithRole($this->b, RoleTemplates::WAREHOUSE);

        Sanctum::actingAs($this->fresh($this->adminA));

        $response = $this->getJson('/api/v1/users')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $ids = collect($response->json('data'))->pluck('id')->all();

        $this->assertContains($warehouseA->id, $ids);
        $this->assertContains($this->adminA->id, $ids);
        $this->assertNotContains($warehouseB->id, $ids);
        $this->assertNotContains($this->adminB->id, $ids);

        $row = collect($response->json('data'))->firstWhere('id', $warehouseA->id);
        $this->assertSame('Warehouse', $row['roles'][0]['name']);
        $this->assertSame(RoleTemplates::WAREHOUSE, $row['roles'][0]['key']);
        $this->assertArrayNotHasKey('password', $row);
    }

    public function test_the_list_can_be_filtered_searched_and_paged(): void
    {
        $accountant = $this->userWithRole($this->a, RoleTemplates::ACCOUNTANT, [
            'name' => 'Zainab Khan',
            'email' => 'zainab@alpha.test',
            'phone' => '0300 555 1111',
        ]);
        $warehouse = $this->userWithRole($this->a, RoleTemplates::WAREHOUSE, ['name' => 'Bilal Ahmed']);
        $warehouse->forceFill(['is_active' => false])->save();

        Sanctum::actingAs($this->fresh($this->adminA));

        $this->getJson('/api/v1/users?q=zainab')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/users?q=0300555')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/users?q=nobody')->assertOk()->assertJsonPath('meta.total', 0);

        $this->getJson('/api/v1/users?is_active=0')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $warehouse->id);
        $this->getJson('/api/v1/users?is_active=1')->assertOk()->assertJsonPath('meta.total', 2);

        $accountantRole = $this->templateRole($this->a, RoleTemplates::ACCOUNTANT);
        $this->getJson("/api/v1/users?role={$accountantRole->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $accountant->id);

        $this->getJson('/api/v1/users?per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 3);
    }

    public function test_the_list_rejects_a_role_of_another_business(): void
    {
        $foreign = $this->templateRole($this->b, RoleTemplates::WAREHOUSE);

        Sanctum::actingAs($this->fresh($this->adminA));

        $this->getJson("/api/v1/users?role={$foreign->id}")
            ->assertStatus(422)
            ->assertJsonValidationErrors('role');
    }

    // ---------------------------------------------------------------- creating

    public function test_admin_creates_a_user_with_roles(): void
    {
        $warehouse = $this->templateRole($this->a, RoleTemplates::WAREHOUSE);
        $accountant = $this->templateRole($this->a, RoleTemplates::ACCOUNTANT);

        Sanctum::actingAs($this->fresh($this->adminA));

        $this->postJson('/api/v1/users', $this->payload([
            'phone' => '0301-111 2222',
            'roles' => [$warehouse->id, $accountant->id],
        ]))
            ->assertCreated()
            ->assertJsonPath('data.name', 'New Person')
            ->assertJsonPath('data.email', 'new.person@alpha.test')
            ->assertJsonPath('data.phone', '03011112222')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.roles.0.name', 'Accountant')
            ->assertJsonPath('data.roles.1.name', 'Warehouse')
            ->assertJsonMissingPath('data.password');

        $created = User::query()->where('email', 'new.person@alpha.test')->firstOrFail();

        $this->assertSame((int) $this->a->id, (int) $created->business_id);
        $this->assertSame(['Accountant', 'Warehouse'], $this->roleNamesOf($created, $this->a));

        $this->postJson('/api/v1/auth/login', ['login' => 'new.person@alpha.test', 'password' => 'secret-pass-1'])
            ->assertOk()
            ->assertJsonPath('user.roles', ['Accountant', 'Warehouse']);
    }

    public function test_a_user_can_be_created_with_a_phone_number_only_and_no_roles(): void
    {
        Sanctum::actingAs($this->fresh($this->adminA));

        $this->postJson('/api/v1/users', $this->payload(['email' => null, 'phone' => '0302 333 4444']))
            ->assertCreated()
            ->assertJsonPath('data.email', null)
            ->assertJsonPath('data.phone', '03023334444')
            ->assertJsonPath('data.roles', []);

        $this->postJson('/api/v1/auth/login', ['login' => '03023334444', 'password' => 'secret-pass-1'])->assertOk();
    }

    public function test_a_user_is_always_created_in_the_callers_business_and_is_never_a_super_admin(): void
    {
        Sanctum::actingAs($this->fresh($this->adminA));

        $this->postJson('/api/v1/users', $this->payload([
            'business_id' => $this->b->id,
            'is_super_admin' => true,
        ]))->assertCreated();

        $created = User::query()->where('email', 'new.person@alpha.test')->firstOrFail();

        $this->assertSame((int) $this->a->id, (int) $created->business_id);
        $this->assertFalse((bool) $created->is_super_admin);
    }

    public function test_a_user_can_be_created_disabled(): void
    {
        Sanctum::actingAs($this->fresh($this->adminA));

        $this->postJson('/api/v1/users', $this->payload(['is_active' => false]))
            ->assertCreated()
            ->assertJsonPath('data.is_active', false);
    }

    public function test_creating_validates_the_input(): void
    {
        $foreignRole = $this->templateRole($this->b, RoleTemplates::WAREHOUSE);

        Sanctum::actingAs($this->fresh($this->adminA));

        $this->postJson('/api/v1/users', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'email', 'phone', 'password']);

        $this->postJson('/api/v1/users', $this->payload(['password' => 'short']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');

        $this->postJson('/api/v1/users', $this->payload(['roles' => [$foreignRole->id]]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('roles.0');

        $this->postJson('/api/v1/users', $this->payload(['roles' => [999999]]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('roles.0');

        $this->assertSame(2, User::query()->count());
    }

    public function test_an_email_or_phone_used_in_any_business_is_rejected(): void
    {
        $this->userWithRole($this->b, RoleTemplates::WAREHOUSE, [
            'email' => 'taken@beta.test',
            'phone' => '+92 300 999 8888',
        ]);

        Sanctum::actingAs($this->fresh($this->adminA));

        $this->postJson('/api/v1/users', $this->payload(['email' => 'TAKEN@beta.test']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');

        $this->postJson('/api/v1/users', $this->payload(['email' => null, 'phone' => '+92-300-999-8888']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('phone');
    }

    // ------------------------------------------------------------------ showing

    public function test_admin_shows_a_user_of_their_business_but_not_of_another(): void
    {
        $warehouseA = $this->userWithRole($this->a, RoleTemplates::WAREHOUSE);
        $warehouseB = $this->userWithRole($this->b, RoleTemplates::WAREHOUSE);

        Sanctum::actingAs($this->fresh($this->adminA));

        $this->getJson("/api/v1/users/{$warehouseA->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $warehouseA->id)
            ->assertJsonPath('data.roles.0.name', 'Warehouse');

        $this->getJson("/api/v1/users/{$warehouseB->id}")->assertNotFound();
        $this->getJson('/api/v1/users/999999')->assertNotFound();
    }

    // ----------------------------------------------------------------- updating

    public function test_admin_updates_the_details_of_a_user(): void
    {
        $target = $this->userWithRole($this->a, RoleTemplates::WAREHOUSE, ['email' => 'old@alpha.test']);

        Sanctum::actingAs($this->fresh($this->adminA));

        $this->putJson("/api/v1/users/{$target->id}", [
            'name' => 'Renamed Person',
            'email' => 'New@Alpha.test',
            'phone' => '0303 444 5555',
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Renamed Person')
            ->assertJsonPath('data.email', 'new@alpha.test')
            ->assertJsonPath('data.phone', '03034445555')
            ->assertJsonPath('data.roles.0.name', 'Warehouse');

        // Sending the user's own email again is not a clash with itself.
        $this->putJson("/api/v1/users/{$target->id}", ['email' => 'new@alpha.test'])->assertOk();
    }

    public function test_updating_can_remove_the_email_while_a_phone_remains(): void
    {
        $target = $this->userWithRole($this->a, RoleTemplates::WAREHOUSE, [
            'email' => 'both@alpha.test',
            'phone' => '0304 111 0000',
        ]);

        Sanctum::actingAs($this->fresh($this->adminA));

        $this->putJson("/api/v1/users/{$target->id}", ['email' => null])
            ->assertOk()
            ->assertJsonPath('data.email', null)
            ->assertJsonPath('data.phone', '03041110000');

        $this->putJson("/api/v1/users/{$target->id}", ['phone' => null])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');
    }

    public function test_updating_rejects_an_email_used_by_another_user(): void
    {
        $first = $this->userWithRole($this->a, RoleTemplates::WAREHOUSE, ['email' => 'first@alpha.test']);
        $second = $this->userWithRole($this->a, RoleTemplates::WAREHOUSE, ['email' => 'second@alpha.test']);

        Sanctum::actingAs($this->fresh($this->adminA));

        $this->putJson("/api/v1/users/{$second->id}", ['email' => 'FIRST@alpha.test'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');

        $this->assertSame('second@alpha.test', $second->fresh()->email);
        $this->assertSame('first@alpha.test', $first->fresh()->email);
    }

    public function test_updating_cannot_change_activation_roles_or_business(): void
    {
        $target = $this->userWithRole($this->a, RoleTemplates::WAREHOUSE);

        Sanctum::actingAs($this->fresh($this->adminA));

        $this->putJson("/api/v1/users/{$target->id}", [
            'name' => 'Still Here',
            'is_active' => false,
            'business_id' => $this->b->id,
            'is_super_admin' => true,
            'roles' => [$this->templateRole($this->a, RoleTemplates::BUSINESS_ADMIN)->id],
        ])->assertOk();

        $target->refresh();
        $this->assertTrue((bool) $target->is_active);
        $this->assertSame((int) $this->a->id, (int) $target->business_id);
        $this->assertFalse((bool) $target->is_super_admin);
        $this->assertSame(['Warehouse'], $this->roleNamesOf($target, $this->a));
    }

    public function test_a_new_password_replaces_the_old_one_and_signs_the_user_out(): void
    {
        $target = $this->userWithRole($this->a, RoleTemplates::WAREHOUSE, ['email' => 'worker@alpha.test']);
        $target->createToken('phone');
        $this->assertSame(1, $target->tokens()->count());

        Sanctum::actingAs($this->fresh($this->adminA));

        $this->putJson("/api/v1/users/{$target->id}", ['password' => 'brand-new-pass-9'])->assertOk();

        $this->assertSame(0, $target->tokens()->count());

        $this->postJson('/api/v1/auth/login', ['login' => 'worker@alpha.test', 'password' => 'secret-pass'])
            ->assertStatus(422);
        $this->postJson('/api/v1/auth/login', ['login' => 'worker@alpha.test', 'password' => 'brand-new-pass-9'])
            ->assertOk();
    }

    public function test_changing_your_own_password_keeps_your_tokens(): void
    {
        $this->adminA->createToken('phone');

        Sanctum::actingAs($this->fresh($this->adminA));

        $this->putJson("/api/v1/users/{$this->adminA->id}", ['password' => 'brand-new-pass-9'])->assertOk();

        $this->assertSame(1, $this->adminA->tokens()->count());
    }

    public function test_admin_cannot_update_a_user_of_another_business(): void
    {
        $foreign = $this->userWithRole($this->b, RoleTemplates::WAREHOUSE, ['name' => 'Beta Worker']);

        Sanctum::actingAs($this->fresh($this->adminA));

        $this->putJson("/api/v1/users/{$foreign->id}", ['name' => 'Hacked'])->assertNotFound();
        $this->postJson("/api/v1/users/{$foreign->id}/disable")->assertNotFound();
        $this->postJson("/api/v1/users/{$foreign->id}/enable")->assertNotFound();

        $foreign->refresh();
        $this->assertSame('Beta Worker', $foreign->name);
        $this->assertTrue((bool) $foreign->is_active);
    }

    // --------------------------------------------------------- disable and enable

    public function test_disabling_blocks_the_user_and_revokes_their_tokens(): void
    {
        $target = $this->userWithRole($this->a, RoleTemplates::WAREHOUSE, ['email' => 'worker@alpha.test']);
        $target->createToken('phone');

        Sanctum::actingAs($this->fresh($this->adminA));

        $this->postJson("/api/v1/users/{$target->id}/disable")
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertSame(0, $target->tokens()->count());

        $this->postJson('/api/v1/auth/login', ['login' => 'worker@alpha.test', 'password' => 'secret-pass'])
            ->assertForbidden();

        // Even a token that somehow survived is refused by the tenant middleware.
        Sanctum::actingAs($this->fresh($target));
        $this->getJson('/api/v1/roles')->assertForbidden();
    }

    public function test_enabling_restores_the_user(): void
    {
        $target = $this->userWithRole($this->a, RoleTemplates::WAREHOUSE, ['email' => 'worker@alpha.test']);
        $target->forceFill(['is_active' => false])->save();

        Sanctum::actingAs($this->fresh($this->adminA));

        $this->postJson("/api/v1/users/{$target->id}/enable")
            ->assertOk()
            ->assertJsonPath('data.is_active', true);

        $this->postJson('/api/v1/auth/login', ['login' => 'worker@alpha.test', 'password' => 'secret-pass'])
            ->assertOk();
    }

    public function test_disabling_and_enabling_twice_is_harmless(): void
    {
        $target = $this->userWithRole($this->a, RoleTemplates::WAREHOUSE);

        Sanctum::actingAs($this->fresh($this->adminA));

        $this->postJson("/api/v1/users/{$target->id}/disable")->assertOk();
        $this->postJson("/api/v1/users/{$target->id}/disable")->assertOk()->assertJsonPath('data.is_active', false);
        $this->postJson("/api/v1/users/{$target->id}/enable")->assertOk();
        $this->postJson("/api/v1/users/{$target->id}/enable")->assertOk()->assertJsonPath('data.is_active', true);
    }

    public function test_you_cannot_disable_your_own_account(): void
    {
        Sanctum::actingAs($this->fresh($this->adminA));

        $this->postJson("/api/v1/users/{$this->adminA->id}/disable")
            ->assertStatus(422)
            ->assertJsonValidationErrors('user');

        $this->assertTrue((bool) $this->adminA->fresh()->is_active);
    }

    // ------------------------------------------------------- the admin role is safe

    public function test_the_last_business_admin_cannot_give_up_the_admin_role(): void
    {
        $warehouseRole = $this->templateRole($this->a, RoleTemplates::WAREHOUSE);

        Sanctum::actingAs($this->fresh($this->adminA));

        $this->putJson("/api/v1/users/{$this->adminA->id}/roles", ['roles' => [$warehouseRole->id]])
            ->assertStatus(422)
            ->assertJsonValidationErrors('roles');

        $this->putJson("/api/v1/users/{$this->adminA->id}/roles", ['roles' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors('roles');

        $this->assertSame(['Business Admin'], $this->roleNamesOf($this->adminA, $this->a));
    }

    public function test_an_admin_can_give_up_the_admin_role_when_another_active_admin_remains(): void
    {
        $this->userWithRole($this->a, RoleTemplates::BUSINESS_ADMIN);
        $warehouseRole = $this->templateRole($this->a, RoleTemplates::WAREHOUSE);

        Sanctum::actingAs($this->fresh($this->adminA));

        $this->putJson("/api/v1/users/{$this->adminA->id}/roles", ['roles' => [$warehouseRole->id]])->assertOk();

        $this->assertSame(['Warehouse'], $this->roleNamesOf($this->adminA, $this->a));
    }

    public function test_a_disabled_admin_does_not_count_as_the_remaining_admin(): void
    {
        $other = $this->userWithRole($this->a, RoleTemplates::BUSINESS_ADMIN);
        $other->forceFill(['is_active' => false])->save();
        $warehouseRole = $this->templateRole($this->a, RoleTemplates::WAREHOUSE);

        Sanctum::actingAs($this->fresh($this->adminA));

        $this->putJson("/api/v1/users/{$this->adminA->id}/roles", ['roles' => [$warehouseRole->id]])
            ->assertStatus(422)
            ->assertJsonValidationErrors('roles');
    }

    public function test_a_user_manager_cannot_manage_admins_or_grant_the_admin_role(): void
    {
        $manager = $this->userWithPermissions($this->a, [Permissions::USERS_VIEW, Permissions::USERS_MANAGE]);
        $worker = $this->userWithRole($this->a, RoleTemplates::WAREHOUSE);
        $adminRole = $this->templateRole($this->a, RoleTemplates::BUSINESS_ADMIN);
        $warehouseRole = $this->templateRole($this->a, RoleTemplates::WAREHOUSE);

        Sanctum::actingAs($manager);

        // Touching an admin is refused outright.
        $this->putJson("/api/v1/users/{$this->adminA->id}", ['name' => 'Taken Over'])->assertForbidden();
        $this->postJson("/api/v1/users/{$this->adminA->id}/disable")->assertForbidden();
        $this->postJson("/api/v1/users/{$this->adminA->id}/enable")->assertForbidden();
        $this->putJson("/api/v1/users/{$this->adminA->id}/roles", ['roles' => [$warehouseRole->id]])->assertForbidden();

        // Making someone an admin (or becoming one) is refused too.
        $this->putJson("/api/v1/users/{$worker->id}/roles", ['roles' => [$adminRole->id]])
            ->assertStatus(422)
            ->assertJsonValidationErrors('roles');
        $this->putJson("/api/v1/users/{$manager->id}/roles", ['roles' => [$adminRole->id]])
            ->assertStatus(422)
            ->assertJsonValidationErrors('roles');

        $this->assertSame('Admin Alpha', $this->adminA->fresh()->name);
        $this->assertTrue((bool) $this->adminA->fresh()->is_active);
        $this->assertSame(['Business Admin'], $this->roleNamesOf($this->adminA, $this->a));
        $this->assertSame(['Warehouse'], $this->roleNamesOf($worker, $this->a));
    }

    public function test_a_user_manager_cannot_create_an_admin_and_nothing_is_left_behind(): void
    {
        $manager = $this->userWithPermissions($this->a, [Permissions::USERS_VIEW, Permissions::USERS_MANAGE]);
        $adminRole = $this->templateRole($this->a, RoleTemplates::BUSINESS_ADMIN);

        Sanctum::actingAs($manager);

        $this->postJson('/api/v1/users', $this->payload(['roles' => [$adminRole->id]]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('roles');

        $this->assertFalse(User::query()->where('email', 'new.person@alpha.test')->exists());
    }

    public function test_a_user_manager_can_manage_ordinary_users(): void
    {
        $manager = $this->userWithPermissions($this->a, [Permissions::USERS_VIEW, Permissions::USERS_MANAGE]);
        $warehouseRole = $this->templateRole($this->a, RoleTemplates::WAREHOUSE);

        Sanctum::actingAs($manager);

        $id = $this->postJson('/api/v1/users', $this->payload(['roles' => [$warehouseRole->id]]))
            ->assertCreated()
            ->json('data.id');

        $this->putJson("/api/v1/users/{$id}", ['name' => 'Edited'])->assertOk();
        $this->postJson("/api/v1/users/{$id}/disable")->assertOk();
        $this->postJson("/api/v1/users/{$id}/enable")->assertOk();
    }

    // ------------------------------------------------------------- authorization

    public function test_a_user_without_user_permissions_is_refused_everywhere(): void
    {
        $warehouse = $this->userWithRole($this->a, RoleTemplates::WAREHOUSE);
        $other = $this->userWithRole($this->a, RoleTemplates::ACCOUNTANT);

        Sanctum::actingAs($warehouse);

        $this->getJson('/api/v1/users')->assertForbidden();
        $this->getJson("/api/v1/users/{$other->id}")->assertForbidden();
        $this->postJson('/api/v1/users', $this->payload())->assertForbidden();
        $this->putJson("/api/v1/users/{$other->id}", ['name' => 'X'])->assertForbidden();
        $this->postJson("/api/v1/users/{$other->id}/disable")->assertForbidden();
        $this->postJson("/api/v1/users/{$other->id}/enable")->assertForbidden();
    }

    public function test_view_only_access_can_read_but_not_change_users(): void
    {
        $viewer = $this->userWithPermissions($this->a, [Permissions::USERS_VIEW]);
        $other = $this->userWithRole($this->a, RoleTemplates::ACCOUNTANT);

        Sanctum::actingAs($viewer);

        $this->getJson('/api/v1/users')->assertOk();
        $this->getJson("/api/v1/users/{$other->id}")->assertOk();
        $this->postJson('/api/v1/users', $this->payload())->assertForbidden();
        $this->putJson("/api/v1/users/{$other->id}", ['name' => 'X'])->assertForbidden();
        $this->postJson("/api/v1/users/{$other->id}/disable")->assertForbidden();
    }

    public function test_the_user_routes_need_a_signed_in_business_user(): void
    {
        $this->getJson('/api/v1/users')->assertUnauthorized();
        $this->postJson('/api/v1/users', $this->payload())->assertUnauthorized();

        Sanctum::actingAs($this->superAdmin());

        // A super admin has no business, so the tenant middleware refuses.
        $this->getJson('/api/v1/users')->assertForbidden();
        $this->postJson('/api/v1/users', $this->payload())->assertForbidden();
    }
}
