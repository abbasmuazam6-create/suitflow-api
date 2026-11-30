<?php

namespace App\Support\Tenancy;

use LogicException;

/**
 * Thrown when code tries to write tenant data without, or across, a business.
 */
class TenantViolationException extends LogicException
{
    public static function missingTenant(object $model): self
    {
        return new self(sprintf(
            'Cannot create %s without a business. Set the tenant context or pass business_id explicitly.',
            $model::class,
        ));
    }

    public static function crossTenantWrite(object $model): self
    {
        return new self(sprintf(
            'Refusing to create %s for a business other than the current tenant.',
            $model::class,
        ));
    }
}
