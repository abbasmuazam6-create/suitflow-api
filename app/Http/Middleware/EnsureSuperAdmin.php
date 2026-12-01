<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Platform routes: only an active super admin may pass.
 *
 * Runs after authentication, e.g. middleware(['auth:sanctum', 'super_admin']).
 * Deliberately does not set a tenant: a super admin has no business.
 */
class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(401, 'Unauthenticated.');
        }

        if (! $user->is_super_admin) {
            abort(403, 'This action is only for platform administrators.');
        }

        if (! $user->is_active) {
            abort(403, 'This account has been disabled.');
        }

        return $next($request);
    }
}
