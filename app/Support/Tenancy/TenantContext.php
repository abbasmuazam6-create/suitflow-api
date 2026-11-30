<?php

namespace App\Support\Tenancy;

use App\Models\Business;
use Closure;

/**
 * Holds the business (tenant) the current request or job is acting for.
 *
 * Registered as a scoped singleton in AppServiceProvider, so every request
 * and every queued job starts with an empty context.
 */
final class TenantContext
{
    private ?int $businessId = null;

    private bool $bypassed = false;

    public function set(Business|int|null $business): void
    {
        $this->businessId = $business instanceof Business
            ? (int) $business->getKey()
            : $business;
    }

    public function id(): ?int
    {
        return $this->businessId;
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
            $this->businessId = $previous;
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
