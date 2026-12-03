<?php

namespace App\Http\Requests\Api\V1\Concerns;

use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;

/**
 * Validation rules that stay inside the current business, so a request can
 * never point at, or collide with, another business's rows.
 */
trait TenantRules
{
    protected function businessId(): int
    {
        return (int) app(TenantContext::class)->id();
    }

    protected function existsInBusiness(string $table, string $column = 'id'): Exists
    {
        return Rule::exists($table, $column)->where('business_id', $this->businessId());
    }

    protected function uniqueInBusiness(string $table, string $column, ?int $ignoreId = null): Unique
    {
        $rule = Rule::unique($table, $column)->where('business_id', $this->businessId());

        return $ignoreId === null ? $rule : $rule->ignore($ignoreId);
    }
}
