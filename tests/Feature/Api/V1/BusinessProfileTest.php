<?php

namespace Tests\Feature\Api\V1;

use App\Models\Business;
use App\Models\User;
use App\Support\Access\RoleTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesBusinesses;
use Tests\TestCase;

class BusinessProfileTest extends TestCase
{
    use CreatesBusinesses, RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private Business $a;

    private Business $b;

    private User $admin;

    private User $adminB;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->a = $this->business('Alpha Suits');
        $this->b = $this->business('Beta Suits');
        $this->admin = $this->userWithRole($this->a, RoleTemplates::BUSINESS_ADMIN);
        $this->adminB = $this->userWithRole($this->b, RoleTemplates::BUSINESS_ADMIN);
    }

    private function png(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('logo.png', base64_decode(self::PNG));
    }

    public function test_the_admin_edits_the_profile_and_everyone_sees_it_in_auth_me(): void
    {
        $this->as($this->admin);

        $this->putJson('/api/v1/business', [
            'name' => 'Alpha Suits Ltd', 'phone' => '0300 1234567', 'email' => 'hello@alpha.test',
            'address' => 'Main Bazaar', 'city' => 'Multan', 'tax_number' => 'NTN-1', 'footer_note' => 'Thank you',
        ])->assertOk()->assertJsonPath('data.name', 'Alpha Suits Ltd')->assertJsonPath('data.has_logo', false);

        $this->getJson('/api/v1/auth/me')->assertOk()
            ->assertJsonPath('data.business.city', 'Multan')
            ->assertJsonPath('data.business.footer_note', 'Thank you')
            ->assertJsonPath('data.business.has_logo', false);
        $this->getJson('/api/v1/business')->assertOk()->assertJsonPath('data.email', 'hello@alpha.test');
    }

    public function test_a_user_without_settings_permission_cannot_change_it(): void
    {
        $rep = $this->userWithRole($this->a, RoleTemplates::REPRESENTATIVE);
        $this->as($rep);

        $this->getJson('/api/v1/business')->assertOk();
        $this->putJson('/api/v1/business', ['name' => 'Hacked'])->assertForbidden();
        $this->postJson('/api/v1/business/logo', ['logo' => $this->png()])->assertForbidden();
        $this->deleteJson('/api/v1/business/logo')->assertForbidden();
    }

    public function test_the_logo_is_stored_served_and_removed(): void
    {
        $this->as($this->admin);
        $this->getJson('/api/v1/business/logo')->assertNotFound();

        $this->postJson('/api/v1/business/logo', ['logo' => $this->png()])->assertOk()
            ->assertJsonPath('data.has_logo', true);
        $this->get('/api/v1/business/logo')->assertOk();
        $this->assertNotEmpty(Storage::disk('local')->allFiles('logos'));

        $this->deleteJson('/api/v1/business/logo')->assertOk()->assertJsonPath('data.has_logo', false);
        $this->assertEmpty(Storage::disk('local')->allFiles('logos'));
    }

    public function test_only_small_png_or_jpeg_logos_are_accepted(): void
    {
        $this->as($this->admin);

        $this->postJson('/api/v1/business/logo', ['logo' => UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')])
            ->assertUnprocessable()->assertJsonValidationErrors('logo');
        $this->postJson('/api/v1/business/logo', [])->assertUnprocessable();
    }

    public function test_one_business_never_sees_anothers_profile_or_logo(): void
    {
        $this->as($this->admin);
        $this->postJson('/api/v1/business/logo', ['logo' => $this->png()])->assertOk();

        $this->as($this->adminB);
        $this->getJson('/api/v1/business')->assertOk()->assertJsonPath('data.name', 'Beta Suits')->assertJsonPath('data.has_logo', false);
        $this->getJson('/api/v1/business/logo')->assertNotFound();
        $this->putJson('/api/v1/business', ['name' => 'Beta Renamed'])->assertOk();
        $this->assertSame('Alpha Suits', $this->a->fresh()->name);
    }
}
