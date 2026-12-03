<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;

/**
 * Module permission checks for controllers: the person needs any one of the
 * permissions. Permissions are data per business, so this never looks at role
 * names.
 */
trait ChecksPermissions
{
    protected function allow(Request $request, string ...$anyOf): void
    {
        $user = $request->user();

        abort_unless(
            collect($anyOf)->contains(fn (string $permission) => $user->can($permission)),
            403,
            'You do not have permission to do this.',
        );
    }
}
