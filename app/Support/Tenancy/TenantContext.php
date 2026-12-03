<?php

namespace App\Support\Tenancy;

use App\Models\Business;
use Closure;
use Spatie\Permission\PermissionRegistrar;

/**
 * Holds the business (tenant) the current request or job is acting for.
 *
 * Registered as a scoped singleton in AppServiceProvider, so every request
 * and every queued job starts with an empty context.
 *
 * The business is also the permission team (spatie/laravel-permission with
 * teams on, team key business_id). Every change of business goes through
 * set(), so the tenant and the permission team can never disagree: the tenant
 * middleware, runAs() for jobs and seeders, and tests all stay consistent.
 */
final class TenantContext
{
    private ?int $businessId = null;

    private bool $bypassed = false;

    private ?Business $business = null;

    public function __construct()
    {
        // A fresh context starts without a permission team too. The registrar
        // outlives a request (queue workers), so reset it here to make sure a
        // job never inherits the previous job's business.
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
    }

    public function set(Business|int|null $business): void
    {
        $this->businessId = $business instanceof Business
            ? (int) $business->getKey()
            : $business;
        $this->business = $business instanceof Business ? $business : null;

        app(PermissionRegistrar::class)->setPermissionsTeamId($this->businessId);
    }

    public function id(): ?int
    {
        return $this->businessId;
    }

    /**
     * The current business model (loaded once per context).
     */
    public function business(): ?Business
    {
        if ($this->businessId === null) {
            return null;
        }

        return $this->business ??= Business::query()->find($this->businessId);
    }

    public function featureEnabled(string $key): bool
    {
        return $this->business()?->featureEnabled($key) ?? false;
    }

    /**
     * Refuse (403) when an option is switched off for the current business.
     */
    public function requireFeature(string $key): void
    {
        abort_unless($this->featureEnabled($key), 403, 'This option is not enabled for your business.');
    }

    public function isBypassed(): bool
    {
        return $this->bypassed;
    }

    /**
     * Run a callback as the given business, then restore the previous context.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public function runAs(Business|int $business, Closure $callback): mixed
    {
        $previous = $this->businessId;
        $this->set($business);

        try {
            return $callback();
        } finally {
            $this->set($previous);
        }
    }

    /**
     * Run a callback with tenant filtering switched off (super admin tools,
     * platform-wide reports). Keep these blocks small and deliberate.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public function withoutTenancy(Closure $callback): mixed
    {
        $previous = $this->bypassed;
        $this->bypassed = true;

        try {
            return $callback();
        } finally {
            $this->bypassed = $previous;
        }
    }
}
