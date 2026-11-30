<?php

return [

    /*
    |--------------------------------------------------------------------------
    | First platform administrator
    |--------------------------------------------------------------------------
    |
    | Created by: php artisan db:seed --class=SuperAdminSeeder
    | Set these in .env (never commit real values).
    |
    */

    'super_admin' => [
        'name' => env('SUPER_ADMIN_NAME', 'Super Admin'),
        'email' => env('SUPER_ADMIN_EMAIL'),
        'password' => env('SUPER_ADMIN_PASSWORD'),
    ],

];
