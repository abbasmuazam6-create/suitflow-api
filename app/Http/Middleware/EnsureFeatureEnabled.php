<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses a route when an option is switched off for the business.
 * Use after the tenant middleware: `feature:expenses`.
 */
class EnsureFeatureEnabled
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        if (! $this->tenant->featureEnabled($feature)) {
            abort(403, 'This option is not enabled for your business.');
        }

        return $next($request);
    }
}
