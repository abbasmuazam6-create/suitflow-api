<?php

use App\Http\Controllers\Api\V1\HealthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1
|--------------------------------------------------------------------------
|
| Public routes first. Business routes go inside a group protected by
| ['auth:sanctum', 'tenant'] once Sanctum is installed (see docs/03-roadmap.md).
|
*/

Route::get('health', HealthController::class)->name('health');
