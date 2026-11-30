<?php

namespace App\Models\Concerns;

use App\Models\Business;
use App\Support\Tenancy\BusinessScope;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantViolationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Add to every model whose table has a business_id column.
 *
 * - All queries are filtered to the current business (BusinessScope).
 * - New rows get business_id from the current business automatically.
 * - Writing into a different business than the current one is refused.
 *
 * Do NOT add this to the User model: users are loaded during authentication,
 * before a tenant exists. Use User::forBusiness() there instead.
 */
trait BelongsToBusiness
{
    public static function bootBelongsToBusiness(): void
    {
        static::addGlobalScope(new BusinessScope);

        static::creating(function (Model $model): void {
            $context = app(TenantContext::class);
            $businessId = $model->getAttribute('business_id');

            if ($businessId === null) {
                if ($context->id() === null) {
                    throw TenantViolationException::missingTenant($model);
                }

                $model->setAttribute('business_id', $context->id());

                return;
            }

            if (! $context->isBypassed()
                && $context->id() !== null
                && (int) $businessId !== $context->id()) {
                throw TenantViolationException::crossTenantWrite($model);
            }
        });
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
