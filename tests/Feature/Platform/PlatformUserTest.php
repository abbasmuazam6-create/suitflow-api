<?php

namespace Tests\Feature\Platform;

use App\Models\Business;
use App\Models\User;
use App\Services\RoleService;
use App\Support\Access\RoleTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\CreatesBusinesses;
use Tests\TestCase;

class PlatformUserTest extends TestCase
{
    use CreatesBusinesses, RefreshDatabase;

    private User $root;

    private Business $a;

    private Business $b;

    private User $adminA;

    private User $staffA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = $this->superAdmin();
        $this->a = $this->business('Alpha Suits');
        $this->b = $this->business('Beta Suits');
        $this->adminA = $this->userWithRole($this->a, RoleTemplates::BUSINESS_ADMIN, ['name' => 'Admin Alpha']);
        $this->staffA = $this->userWithRole($this->a, RoleTemplates::WAREHOUSE, ['name' => 'Store Keeper']);
    }

    private function roleId(Business $business, string $key): int
    {
        return (int) $this->templateRole($business, $key)->id;
    }

    /**
     * @return list<int>
     */
    private function assignedRoleIds(User $user): array
    {
        return DB::table('model_has_roles')
            ->where('model_id', $user->id)
            ->orderBy('role_id')
            ->pluck('role_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function test_the_list_filters_by_business_status_and_search(): void
    {
        $other = $this->userWithRole($this->b, RoleTemplates::ACCOUNTANT, ['name' => 'Beta Accounts']);
        $this->staffA->forceFill(['is_active' => false])->save();

        $this->actingAs($this->root)->get(route('platform.users.index'))
            ->assertOk()
            ->assertSee('Admin Alpha')
            ->assertSee('Beta Accounts')
            ->assertDontSee('root@example.com');

        $this->actingAs($this->root)->get(route('platform.users.index', ['business' => $this->b->id]))
            ->assertViewHas('users', fn ($page) => $page->pluck('id')->all() === [$other->id]);

        $this->actingAs($this->root)->get(route('platform.users.index', ['status' => 'disabled']))
            ->assertViewHas('users', fn ($page) => $page->pluck('id')->all() === [$this->staffA->id]);

        $this->actingAs($this->root)->get(route('platform.users.index', ['q' => 'Store']))
            ->assertViewHas('users', fn ($page) => $page->pluck('id')->all() === [$this->staffA->id]);
    }

    public function test_empty_filter_fields_are_accepted(): void
    {
        $this->actingAs($this->root)
            ->get(route('platform.users.index', ['q' => '', 'business' => '', 'status' => '', 'per_page' => '']))
            ->assertOk();
    }

    public function test_the_create_form_renders_with_every_business_role_set(): void
    {
        $this->actingAs($this->root)->get(route('platform.users.create', ['business' => $this->b->id]))
            ->assertOk()
            ->assertViewHas('rolesByBusiness', fn ($sets) => count($sets[$this->a->id]) === 5 && count($sets[$this->b->id]) === 5);
    }

    public function test_a_user_is_added_to_a_business_with_roles(): void
    {
        $role = $this->roleId($this->b, RoleTemplates::PRODUCTION);

        $this->actingAs($this->root)
            ->post(route('platform.users.store'), [
                'business_id' => $this->b->id,
                'name' => 'Beta Maker',
                'email' => 'Maker@Beta.test',
                'phone' => '',
                'password' => 'secret-pass',
                'roles' => [$role],
            ])
            ->assertRedirect(route('platform.users.index', ['business' => $this->b->id]))
            ->assertSessionHas('status', 'User added.');

        $user = User::query()->where('email', 'maker@beta.test')->firstOrFail();
        $this->assertSame($this->b->id, $user->business_id);
        $this->assertFalse($user->is_super_admin);
        $this->assertSame([$role], $this->assignedRoleIds($user));
        $this->assertTrue(Hash::check('secret-pass', $user->password));
    }

    public function test_a_role_of_another_business_is_rejected(): void
    {
        $foreign = $this->roleId($this->a, RoleTemplates::WAREHOUSE);

        $this->actingAs($this->root)
            ->post(route('platform.users.store'), [
                'business_id' => $this->b->id,
                'name' => 'Beta Maker',
                'email' => 'maker@beta.test',
                'password' => 'secret-pass',
                'roles' => [$foreign],
            ])
            ->assertSessionHasErrors('roles.0');

        $this->assertNull(User::query()->where('email', 'maker@beta.test')->first());
    }

    public function test_a_user_needs_an_email_or_phone_and_a_real_business(): void
    {
        $this->actingAs($this->root)
            ->post(route('platform.users.store'), [
                'business_id' => 9999,
                'name' => 'No Login',
                'password' => 'secret-pass',
            ])
            ->assertSessionHasErrors(['business_id', 'email', 'phone']);
    }

    public function test_the_edit_form_renders(): void
    {
        $this->actingAs($this->root)->get(route('platform.users.edit', $this->staffA->id))
            ->assertOk()
            ->assertSee('Store Keeper')
            ->assertSee('Move to another business');
    }

    public function test_a_super_admin_cannot_be_opened_as_a_business_user(): void
    {
        $this->actingAs($this->root)->get(route('platform.users.edit', $this->root->id))->assertNotFound();
        $this->actingAs($this->root)
            ->put(route('platform.users.update', $this->root->id), ['name' => 'Hacked', 'email' => 'root@example.com'])
            ->assertNotFound();
    }

    public function test_editing_with_a_blank_password_keeps_the_current_one(): void
    {
        $this->staffA->createToken('phone');
        $before = $this->staffA->fresh()->password;
        $accountant = $this->roleId($this->a, RoleTemplates::ACCOUNTANT);

        $this->actingAs($this->root)
            ->put(route('platform.users.update', $this->staffA->id), [
                'name' => 'Store Manager',
                'email' => $this->staffA->email,
                'phone' => '',
                'password' => '',
                'roles' => [$accountant],
            ])
            ->assertRedirect(route('platform.users.edit', $this->staffA->id))
            ->assertSessionHas('status', 'Changes saved.');

        $fresh = $this->staffA->fresh();
        $this->assertSame('Store Manager', $fresh->name);
        $this->assertSame($before, $fresh->password);
        $this->assertSame([$accountant], $this->assignedRoleIds($fresh));
    }

    public function test_setting_a_new_password_signs_the_user_out_everywhere(): void
    {
        $this->staffA->createToken('phone');

        $this->actingAs($this->root)
            ->put(route('platform.users.update', $this->staffA->id), [
                'name' => $this->staffA->name,
                'email' => $this->staffA->email,
                'password' => 'brand-new-pass',
                'roles' => [$this->roleId($this->a, RoleTemplates::WAREHOUSE)],
            ])
            ->assertRedirect();

        $this->assertTrue(Hash::check('brand-new-pass', $this->staffA->fresh()->password));
        $this->assertSame(0, $this->staffA->tokens()->count());
    }

    public function test_a_role_from_another_business_cannot_be_given_when_editing(): void
    {
        $foreign = $this->roleId($this->b, RoleTemplates::WAREHOUSE);

        $this->actingAs($this->root)
            ->put(route('platform.users.update', $this->staffA->id), [
                'name' => $this->staffA->name,
                'email' => $this->staffA->email,
                'roles' => [$foreign],
            ])
            ->assertSessionHasErrors('roles.0');
    }

    public function test_the_only_active_business_admin_cannot_lose_the_admin_role(): void
    {
        $this->actingAs($this->root)
            ->put(route('platform.users.update', $this->adminA->id), [
                'name' => $this->adminA->name,
                'email' => $this->adminA->email,
                'roles' => [],
            ])
            ->assertSessionHasErrors();

        $this->assertTrue(app(RoleService::class)->isBusinessAdmin($this->adminA->fresh()));
    }

    public function test_the_super_admin_can_make_someone_a_business_admin(): void
    {
        $admin = $this->roleId($this->a, RoleTemplates::BUSINESS_ADMIN);

        $this->actingAs($this->root)
            ->put(route('platform.users.update', $this->staffA->id), [
                'name' => $this->staffA->name,
                'email' => $this->staffA->email,
                'roles' => [$admin],
            ])
            ->assertSessionHasNoErrors();

        $this->assertTrue(app(RoleService::class)->isBusinessAdmin($this->staffA->fresh()));
    }

    public function test_a_user_can_be_disabled_and_enabled(): void
    {
        $this->staffA->createToken('phone');

        $this->actingAs($this->root)
            ->post(route('platform.users.disable', $this->staffA->id))
            ->assertRedirect(route('platform.users.edit', $this->staffA->id))
            ->assertSessionHas('status');

        $this->assertFalse($this->staffA->fresh()->is_active);
        $this->assertSame(0, $this->staffA->tokens()->count());

        $this->actingAs($this->root)
            ->post(route('platform.users.enable', $this->staffA->id))
            ->assertRedirect(route('platform.users.edit', $this->staffA->id));

        $this->assertTrue($this->staffA->fresh()->is_active);
    }

    public function test_the_only_active_business_admin_cannot_be_disabled(): void
    {
        $this->actingAs($this->root)
            ->post(route('platform.users.disable', $this->adminA->id))
            ->assertSessionHasErrors();

        $this->assertTrue($this->adminA->fresh()->is_active);
    }

    public function test_a_user_moves_to_another_business_with_new_roles(): void
    {
        $this->staffA->createToken('phone');
        $target = $this->roleId($this->b, RoleTemplates::REPRESENTATIVE);

        $this->actingAs($this->root)
            ->put(route('platform.users.move', $this->staffA->id), [
                'target_business_id' => $this->b->id,
                'target_roles' => [$target],
            ])
            ->assertRedirect(route('platform.users.edit', $this->staffA->id))
            ->assertSessionHas('status');

        $fresh = $this->staffA->fresh();
        $this->assertSame($this->b->id, $fresh->business_id);
        $this->assertSame([$target], $this->assignedRoleIds($fresh));
        $this->assertSame(0, $fresh->tokens()->count());
    }

    public function test_moving_to_the_same_business_is_an_error(): void
    {
        $this->actingAs($this->root)
            ->put(route('platform.users.move', $this->staffA->id), ['target_business_id' => $this->a->id])
            ->assertSessionHasErrors('target_business_id', null, 'move');
    }

    public function test_the_only_active_business_admin_cannot_be_moved_away(): void
    {
        $this->actingAs($this->root)
            ->put(route('platform.users.move', $this->adminA->id), ['target_business_id' => $this->b->id])
            ->assertSessionHasErrors('target_business_id', null, 'move');

        $this->assertSame($this->a->id, $this->adminA->fresh()->business_id);
    }

    public function test_a_role_of_the_wrong_business_cannot_be_used_when_moving(): void
    {
        $wrong = $this->roleId($this->a, RoleTemplates::WAREHOUSE);

        $this->actingAs($this->root)
            ->put(route('platform.users.move', $this->staffA->id), [
                'target_business_id' => $this->b->id,
                'target_roles' => [$wrong],
            ])
            ->assertSessionHasErrors('target_roles.0', null, 'move');

        $this->assertSame($this->a->id, $this->staffA->fresh()->business_id);
    }
}
