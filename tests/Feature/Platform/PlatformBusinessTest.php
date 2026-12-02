<?php

namespace Tests\Feature\Platform;

use App\Enums\BusinessStatus;
use App\Models\Business;
use App\Models\User;
use App\Services\RoleService;
use App\Support\Access\RoleTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\Concerns\CreatesBusinesses;
use Tests\TestCase;

class PlatformBusinessTest extends TestCase
{
    use CreatesBusinesses, RefreshDatabase;

    private User $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = $this->superAdmin();
    }

    public function test_the_list_shows_businesses_and_filters_by_status_and_search(): void
    {
        $alpha = $this->business('Alpha Suits');
        $beta = $this->business('Beta Suits');
        $beta->forceFill(['status' => BusinessStatus::Suspended])->save();

        $this->actingAs($this->root)->get(route('platform.businesses.index'))
            ->assertOk()
            ->assertSee('Alpha Suits')
            ->assertSee('Beta Suits');

        $this->actingAs($this->root)->get(route('platform.businesses.index', ['status' => 'suspended']))
            ->assertViewHas('businesses', fn ($page) => $page->pluck('id')->all() === [$beta->id]);

        $this->actingAs($this->root)->get(route('platform.businesses.index', ['q' => 'Alpha']))
            ->assertViewHas('businesses', fn ($page) => $page->pluck('id')->all() === [$alpha->id]);
    }

    public function test_empty_filter_fields_are_accepted(): void
    {
        $this->actingAs($this->root)
            ->get(route('platform.businesses.index', ['q' => '', 'status' => '', 'per_page' => '']))
            ->assertOk();
    }

    public function test_the_create_form_renders(): void
    {
        $this->actingAs($this->root)->get(route('platform.businesses.create'))
            ->assertOk()
            ->assertSee('First admin');
    }

    public function test_adding_a_business_creates_its_roles_and_first_admin(): void
    {
        $this->actingAs($this->root)
            ->post(route('platform.businesses.store'), [
                'name' => 'Gamma Suits',
                'phone' => '0300 1234567',
                'address' => 'Main bazaar',
                'manufacturing_enabled' => '0',
                'admin' => [
                    'name' => 'Gamma Owner',
                    'email' => 'Owner@Gamma.test',
                    'phone' => '',
                    'password' => 'secret-pass',
                ],
            ])
            ->assertRedirect(route('platform.businesses.index'))
            ->assertSessionHas('status');

        $business = Business::query()->where('name', 'Gamma Suits')->firstOrFail();
        $admin = User::query()->where('email', 'owner@gamma.test')->firstOrFail();

        $this->assertSame($business->id, $admin->business_id);
        $this->assertTrue(app(RoleService::class)->isBusinessAdmin($admin));
        $this->assertFalse($business->manufacturingEnabled());
        $this->assertSame(5, Role::query()->where('business_id', $business->id)->count());
    }

    public function test_adding_a_business_needs_a_name_and_an_admin_login(): void
    {
        $this->actingAs($this->root)
            ->post(route('platform.businesses.store'), [
                'name' => '',
                'admin' => ['name' => 'Someone', 'password' => 'secret-pass'],
            ])
            ->assertSessionHasErrors(['name', 'admin.email']);

        $this->assertSame(0, Business::query()->count());
    }

    public function test_the_admin_password_is_not_flashed_back_after_an_error(): void
    {
        $this->actingAs($this->root)
            ->from(route('platform.businesses.create'))
            ->post(route('platform.businesses.store'), [
                'name' => '',
                'admin' => ['name' => 'Someone', 'email' => 'x@example.com', 'password' => 'secret-pass'],
            ]);

        $this->assertNull(session()->getOldInput('admin.password'));
    }

    public function test_a_business_can_be_edited(): void
    {
        $business = $this->business('Alpha Suits');

        $this->actingAs($this->root)->get(route('platform.businesses.edit', $business))
            ->assertOk()
            ->assertSee('Alpha Suits');

        $this->actingAs($this->root)
            ->put(route('platform.businesses.update', $business), [
                'name' => 'Alpha Tailors',
                'phone' => '021 555 0100',
                'address' => '',
                'manufacturing_enabled' => '0',
            ])
            ->assertRedirect(route('platform.businesses.edit', $business))
            ->assertSessionHas('status', 'Changes saved.');

        $business->refresh();
        $this->assertSame('Alpha Tailors', $business->name);
        $this->assertSame('alpha-suits', $business->slug);
        $this->assertFalse($business->manufacturingEnabled());
    }

    public function test_a_business_can_be_suspended_and_activated(): void
    {
        $business = $this->business('Alpha Suits');
        $admin = $this->userWithRole($business, RoleTemplates::BUSINESS_ADMIN);

        $this->actingAs($this->root)
            ->post(route('platform.businesses.suspend', $business))
            ->assertRedirect(route('platform.businesses.edit', $business));
        $this->assertSame(BusinessStatus::Suspended, $business->fresh()->status);

        $this->actingAs($this->root)
            ->post(route('platform.businesses.activate', $business))
            ->assertRedirect(route('platform.businesses.edit', $business));
        $this->assertSame(BusinessStatus::Active, $business->fresh()->status);
        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_an_unknown_business_is_a_404(): void
    {
        $this->actingAs($this->root)->get('/admin/businesses/9999/edit')->assertNotFound();
    }
}
