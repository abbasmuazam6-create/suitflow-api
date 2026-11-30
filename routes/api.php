<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API routes
|--------------------------------------------------------------------------
|
| Everything here is served under /api. Each version lives in its own file
| (routes/api/v1.php, ...) so a breaking change can ship as /api/v2 without
| breaking app versions that are already installed on phones.
|
*/

Route::prefix('v1')->name('api.v1.')->group(base_path('routes/api/v1.php'));
