<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the authenticated user's business and makes it the current tenant.
 *
 * Must run after authentication, e.g. middleware(['auth:sanctum', 'tenant']).
 */
class SetCurrentBusiness
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(401, 'Unauthenticated.');
        }

        if (! $user->is_active) {
            abort(403, 'This account has been disabled.');
        }

        $business = $user->business;

        if ($business === null) {
            abort(403, 'This account is not linked to a business.');
        }

        if (! $business->isActive()) {
            abort(403, 'This business is suspended.');
        }

        // Sets the tenant and the permission team (business id) together.
        $this->tenant->set($business);

        // Roles are cached per team on the model; make sure they are loaded
        // for this business only.
        $user->unsetRelation('roles')->unsetRelation('permissions');

        return $next($request);
    }
}
