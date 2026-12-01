<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Support\PhoneNumber;
use App\Support\Tenancy\TenantContext;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * Deliberately not tenant-scoped: the user is loaded during authentication,
 * before the current business is known. Use User::forBusiness() for
 * business-level queries. business_id and is_super_admin are not mass
 * assignable; set them explicitly in services.
 *
 * Users sign in with an email address or a phone number. Either may be empty
 * (never both, enforced when users are created); values are normalised on write.
 *
 * Roles come from spatie/laravel-permission with teams on: the team is the
 * business, so a user's roles are only visible while that business is the
 * current permission team (see TenantContext). Super admins have no business
 * and no roles; they pass authorization through the Gate::before bypass.
 */
#[Fillable(['name', 'email', 'password', 'phone', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'is_super_admin' => 'boolean',
        ];
    }

    protected function email(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value) => ($value === null || trim($value) === '')
                ? null
                : Str::lower(trim($value)),
        );
    }

    protected function phone(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value) => ($value === null || trim($value) === '')
                ? null
                : PhoneNumber::normalize($value),
        );
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Role names and permission names of this user inside their own business.
     *
     * Works outside the tenant middleware too (login, /auth/me): it runs in the
     * user's business, then restores whatever context was active before.
     *
     * @return array{roles: list<string>, permissions: list<string>}
     */
    public function accessInBusiness(): array
    {
        if ($this->business_id === null) {
            return ['roles' => [], 'permissions' => []];
        }

        return app(TenantContext::class)->runAs((int) $this->business_id, function (): array {
            $this->unsetRelation('roles')->unsetRelation('permissions');

            $access = [
                'roles' => $this->getRoleNames()->sort()->values()->all(),
                'permissions' => $this->getAllPermissions()->pluck('name')->sort()->values()->all(),
            ];

            $this->unsetRelation('roles')->unsetRelation('permissions');

            return $access;
        });
    }

    /**
     * @param  Builder<User>  $query
     */
    public function scopeForBusiness(Builder $query, Business|int $business): void
    {
        $query->where(
            'business_id',
            $business instanceof Business ? $business->getKey() : $business,
        );
    }
}
