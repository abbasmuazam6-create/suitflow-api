<?php

/*
|--------------------------------------------------------------------------
| spatie/laravel-permission overrides
|--------------------------------------------------------------------------
|
| Only the settings SuitFlow changes live here. Everything else falls back to
| the package defaults, which the package merges in at boot.
|
| Teams are ON from day one, and the team is the business:
| roles and role assignments are stored per business_id. Turning teams on
| after the first migration is painful, so do not change these two values.
|
| Permissions are global and defined in code (App\Support\Access\Permissions).
| Roles are per business (App\Support\Access\RoleTemplates).
|
*/

return [

    'teams' => true,

    'column_names' => [
        'role_pivot_key' => null, // default: role_id
        'permission_pivot_key' => null, // default: permission_id
        'model_morph_key' => 'model_id',
        'team_foreign_key' => 'business_id',
    ],

];
