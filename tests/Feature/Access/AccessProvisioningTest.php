<?php

namespace Tests\Feature\Access;

use App\Models\User;
use App\Services\AccessProvisioner;
use App\Services\RoleService;
use App\Support\Access\Permissions;
use App\Support\Access\RoleTemplates;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\CreatesBusinesses;
use Tests\TestCase;

class AccessProvisioningTest extends TestCase
{
    use CreatesBusinesses, RefreshDatabase;

    public function test_a_new_business_gets_the_five_template_roles(): void
    {
        $business = $this->business('Alpha Suits');

        $roles = Role::query()->where('business_id', $business->id)->orderBy('key')->pluck('key')->all();

        $this->assertSame(
            ['accountant', 'business_admin', 'production', 'representative', 'warehouse'],
            $roles,
        );
    }

    public function test_the_business_admin_role_holds_every_permission(): void
    {
        $business = $this->business('Alpha Suits');

        $role = $this->templateRole($business, RoleTemplates::BUSINESS_ADMIN);

        $this->assertEqualsCanonicalizing(
            Permissions::all(),
            $role->permissions->pluck('name')->all(),
        );
    }

    public function test_provisioning_twice_does_not_duplicate_or_overwrite_roles(): void
    {
        $business = $this->business('Alpha Suits');
        $warehouse = $this->templateRole($business, RoleTemplates::WAREHOUSE);
        $warehouse->syncPermissions([Permissions::INVENTORY_VIEW]);

        app(AccessProvisioner::class)->provisionRoles($business);

        $this->assertSame(5, Role::query()->where('business_id', $business->id)->count());
        $this->assertSame(
            [Permissions::INVENTORY_VIEW],
            $this->templateRole($business, RoleTemplates::WAREHOUSE)->permissions->pluck('name')->all(),
        );
    }

    public function test_businesses_have_separate_roles_with_the_same_names(): void
    {
        $a = $this->business('Alpha Suits');
        $b = $this->business('Beta Suits');

        $this->assertNotSame(
            $this->templateRole($a, RoleTemplates::WAREHOUSE)->id,
            $this->templateRole($b, RoleTemplates::WAREHOUSE)->id,
        );
        $this->assertSame(10, Role::query()->count());
    }

    public function test_permission_checks_respect_the_team(): void
    {
        $a = $this->business('Alpha Suits');
        $b = $this->business('Beta Suits');
        $user = $this->userWithRole($a, RoleTemplates::WAREHOUSE);
        $context = app(TenantContext::class);

        $inOwnBusiness = $context->runAs($a, fn () => User::query()->findOrFail($user->id)->can(Permissions::INVENTORY_MANAGE));
        $inOtherBusiness = $context->runAs($b, fn () => User::query()->findOrFail($user->id)->can(Permissions::INVENTORY_MANAGE));

        $this->assertTrue($inOwnBusiness);
        $this->assertFalse($inOtherBusiness);
    }

    public function test_the_team_is_restored_after_run_as(): void
    {
        $a = $this->business('Alpha Suits');
        $b = $this->business('Beta Suits');
        $context = app(TenantContext::class);

        $registrar = app(PermissionRegistrar::class);

        $context->set($a);
        $context->runAs($b, fn () => $this->assertSame($b->id, $registrar->getPermissionsTeamId()));

        $this->assertSame($a->id, $registrar->getPermissionsTeamId());
    }

    public function test_a_user_cannot_be_given_a_role_from_another_business(): void
    {
        $a = $this->business('Alpha Suits');
        $b = $this->business('Beta Suits');
        $user = $this->userWithRole($a, RoleTemplates::WAREHOUSE);
        $foreignRole = $this->templateRole($b, RoleTemplates::ACCOUNTANT);

        try {
            app(RoleService::class)->assign($user, [$foreignRole->id], $a->id);
            $this->fail('A role of another business was accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('roles', $e->errors());
        }

        $this->assertSame(
            ['Warehouse'],
            app(TenantContext::class)->runAs($a, fn () => User::query()->findOrFail($user->id)->getRoleNames()->all()),
        );
    }

    public function test_the_super_admin_passes_every_check_without_a_role(): void
    {
        $root = $this->superAdmin();

        $this->assertTrue($root->can(Permissions::ROLES_MANAGE));
        $this->assertTrue($root->can('anything.not.defined'));
    }

    public function test_a_normal_user_is_not_given_unknown_abilities(): void
    {
        $user = $this->userWithRole($this->business('Alpha Suits'), RoleTemplates::WAREHOUSE);

        $this->assertFalse($user->can('anything.not.defined'));
    }
}
