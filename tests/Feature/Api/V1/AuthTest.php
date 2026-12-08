<?php

namespace Tests\Feature\Api\V1;

use App\Enums\BusinessStatus;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private function business(BusinessStatus $status = BusinessStatus::Active): Business
    {
        return Business::create([
            'name' => 'Acme Suits',
            'slug' => 'acme-suits',
            'status' => $status,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function user(Business $business, array $attributes = []): User
    {
        $user = new User(array_merge([
            'name' => 'Rep One',
            'email' => 'rep@example.com',
            'password' => 'secret-pass',
        ], $attributes));
        $user->business_id = $business->id;
        $user->save();

        return $user;
    }

    public function test_user_can_log_in_with_email(): void
    {
        $this->user($this->business());

        $this->postJson('/api/v1/auth/login', [
            'login' => 'REP@example.com',
            'password' => 'secret-pass',
        ])
            ->assertOk()
            ->assertJsonStructure(['token', 'token_type', 'user' => ['id', 'name', 'business']])
            ->assertJsonPath('user.business.name', 'Acme Suits');
    }

    public function test_user_can_log_in_with_phone(): void
    {
        $this->user($this->business(), ['email' => null, 'phone' => '+92 300 1234567']);

        $this->postJson('/api/v1/auth/login', [
            'login' => '+92-300-1234567',
            'password' => 'secret-pass',
        ])
            ->assertOk()
            ->assertJsonPath('user.phone', '+923001234567');
    }

    public function test_a_phone_matches_whichever_pakistani_format_was_used(): void
    {
        $this->user($this->business(), ['email' => null, 'phone' => '0300-1234567']);

        foreach (['03001234567', '+92 300 1234567', '923001234567'] as $login) {
            $this->postJson('/api/v1/auth/login', ['login' => $login, 'password' => 'secret-pass'])
                ->assertOk();
        }
    }

    public function test_an_email_without_a_dot_can_log_in(): void
    {
        $this->user($this->business(), ['email' => 'ali@shop']);

        $this->postJson('/api/v1/auth/login', ['login' => 'Ali@Shop', 'password' => 'secret-pass'])
            ->assertOk();
    }

    public function test_wrong_password_is_rejected(): void
    {
        $this->user($this->business());

        $this->postJson('/api/v1/auth/login', [
            'login' => 'rep@example.com',
            'password' => 'wrong',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('login');
    }

    public function test_disabled_user_is_rejected(): void
    {
        $this->user($this->business(), ['is_active' => false]);

        $this->postJson('/api/v1/auth/login', [
            'login' => 'rep@example.com',
            'password' => 'secret-pass',
        ])->assertForbidden();
    }

    public function test_user_of_suspended_business_is_rejected(): void
    {
        $this->user($this->business(BusinessStatus::Suspended));

        $this->postJson('/api/v1/auth/login', [
            'login' => 'rep@example.com',
            'password' => 'secret-pass',
        ])->assertForbidden();
    }

    public function test_super_admin_can_log_in_without_a_business(): void
    {
        $admin = new User([
            'name' => 'Root',
            'email' => 'root@example.com',
            'password' => 'secret-pass',
        ]);
        $admin->is_super_admin = true;
        $admin->save();

        $this->postJson('/api/v1/auth/login', [
            'login' => 'root@example.com',
            'password' => 'secret-pass',
        ])
            ->assertOk()
            ->assertJsonPath('user.is_super_admin', true)
            ->assertJsonPath('user.business', null);
    }

    public function test_me_requires_a_token_and_returns_the_user(): void
    {
        $this->user($this->business());

        $this->getJson('/api/v1/auth/me')->assertUnauthorized();

        $token = $this->postJson('/api/v1/auth/login', [
            'login' => 'rep@example.com',
            'password' => 'secret-pass',
        ])->json('token');

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'rep@example.com');
    }

    public function test_logout_revokes_the_token(): void
    {
        $this->user($this->business());

        $token = $this->postJson('/api/v1/auth/login', [
            'login' => 'rep@example.com',
            'password' => 'secret-pass',
        ])->json('token');

        $this->assertDatabaseCount('personal_access_tokens', 1);

        $this->withToken($token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
