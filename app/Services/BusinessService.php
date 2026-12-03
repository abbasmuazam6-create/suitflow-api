<?php

namespace App\Services;

use App\Enums\BusinessStatus;
use App\Models\Business;
use App\Models\User;
use App\Support\Access\RoleTemplates;
use App\Support\LikePattern;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Platform-level business management, used by the super admin only.
 *
 * Businesses are the tenant table and are not scoped, so nothing here needs a
 * tenant context except when it acts inside the new business.
 */
class BusinessService
{
    public function __construct(
        private readonly AccessProvisioner $access,
        private readonly TenantContext $tenant,
        private readonly ProductionStageService $stages,
    ) {}

    /**
     * @return LengthAwarePaginator<int, Business>
     */
    public function paginate(?string $status, ?string $search, int $perPage = 25): LengthAwarePaginator
    {
        return Business::query()
            ->withCount('users')
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->when($search !== null && $search !== '', function ($query) use ($search) {
                $like = LikePattern::contains($search);

                $query->where(function ($inner) use ($like) {
                    $inner->where('name', 'like', $like)->orWhere('slug', 'like', $like);
                });
            })
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($perPage);
    }

    /**
     * Register a business together with its template roles and its first
     * business admin. Everything happens in one transaction: if any step
     * fails, nothing is left behind.
     *
     * The new business starts with fresh, empty data.
     *
     * @param  array{name: string, phone?: ?string, address?: ?string, manufacturing_enabled?: bool, features?: array<string, bool>}  $data
     * @param  array{name: string, email?: ?string, phone?: ?string, password: string}  $admin
     * @return array{business: Business, admin: User}
     */
    public function create(array $data, array $admin): array
    {
        return DB::transaction(function () use ($data, $admin): array {
            $business = new Business([
                'name' => $data['name'],
                'slug' => $this->uniqueSlug($data['name']),
                'phone' => $data['phone'] ?? null,
                'address' => $data['address'] ?? null,
                'status' => BusinessStatus::Active,
            ]);
            $business->setManufacturingEnabled((bool) ($data['manufacturing_enabled'] ?? true));
            foreach ($data['features'] ?? [] as $key => $enabled) {
                $business->setFeature((string) $key, (bool) $enabled);
            }
            $business->save();

            $this->access->provisionRoles($business);
            $this->stages->seedDefaults($business);

            $user = new User([
                'name' => $admin['name'],
                'email' => $admin['email'] ?? null,
                'phone' => $admin['phone'] ?? null,
                'password' => $admin['password'],
            ]);
            $user->business_id = $business->getKey();
            $user->save();

            $role = $this->access->templateRole($business, RoleTemplates::BUSINESS_ADMIN);
            $this->tenant->runAs($business, fn () => $user->assignRole($role));

            return ['business' => $business->loadCount('users'), 'admin' => $user];
        });
    }

    /**
     * Change the basic details of a business. The slug never changes, and the
     * status has its own operations (suspend, activate).
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Business $business, array $data): Business
    {
        if (array_key_exists('manufacturing_enabled', $data)) {
            $business->setManufacturingEnabled((bool) $data['manufacturing_enabled']);
        }

        foreach ($data['features'] ?? [] as $key => $enabled) {
            $business->setFeature((string) $key, (bool) $enabled);
        }

        $business->fill(Arr::only($data, ['name', 'phone', 'address']));
        $business->save();

        return $business->loadCount('users');
    }

    /**
     * Block a business: its users can no longer sign in, and tokens they
     * already hold are refused by the tenant middleware. Data is kept.
     */
    public function suspend(Business $business): Business
    {
        return $this->setStatus($business, BusinessStatus::Suspended);
    }

    public function activate(Business $business): Business
    {
        return $this->setStatus($business, BusinessStatus::Active);
    }

    private function setStatus(Business $business, BusinessStatus $status): Business
    {
        $business->status = $status;
        $business->save();

        return $business->loadCount('users');
    }

    /**
     * A readable, unique slug from the business name. Soft-deleted businesses
     * keep their slug, so they count too.
     */
    private function uniqueSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name), 60, '');
        $base = $base !== '' ? $base : 'business';

        $slug = $base;
        $suffix = 2;

        while (Business::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }
}
