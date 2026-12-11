<?php

use App\Http\Controllers\Api\V1\Admin\BusinessController as AdminBusinessController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BusinessProfileController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\PermissionController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\UserRoleController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1
|--------------------------------------------------------------------------
|
| Public routes first. Business routes go inside a group protected by
| ['auth:sanctum', 'tenant']; platform (super admin) routes use
| 'auth:sanctum' only.
|
*/

Route::get('health', HealthController::class)->name('health');

Route::prefix('auth')->name('auth.')->group(function () {
    Route::post('login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('login');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('me', [AuthController::class, 'me'])->name('me');
    });
});

// Platform routes: super admin only, no tenant (a super admin has no business).
Route::middleware(['auth:sanctum', 'super_admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('businesses', [AdminBusinessController::class, 'index'])->name('businesses.index');
    Route::post('businesses', [AdminBusinessController::class, 'store'])->name('businesses.store');
    Route::get('businesses/{business}', [AdminBusinessController::class, 'show'])->whereNumber('business')->name('businesses.show');
    Route::match(['put', 'patch'], 'businesses/{business}', [AdminBusinessController::class, 'update'])->whereNumber('business')->name('businesses.update');
    Route::post('businesses/{business}/suspend', [AdminBusinessController::class, 'suspend'])->whereNumber('business')->name('businesses.suspend');
    Route::post('businesses/{business}/activate', [AdminBusinessController::class, 'activate'])->whereNumber('business')->name('businesses.activate');
});

// Business routes: everything below acts inside the signed-in user's business.
Route::middleware(['auth:sanctum', 'tenant'])->group(function () {
    Route::get('permissions', [PermissionController::class, 'index'])->name('permissions.index');

    Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
    Route::post('roles', [RoleController::class, 'store'])->name('roles.store');
    Route::get('roles/{role}', [RoleController::class, 'show'])->whereNumber('role')->name('roles.show');
    Route::match(['put', 'patch'], 'roles/{role}', [RoleController::class, 'update'])->whereNumber('role')->name('roles.update');
    Route::delete('roles/{role}', [RoleController::class, 'destroy'])->whereNumber('role')->name('roles.destroy');

    Route::get('users', [UserController::class, 'index'])->name('users.index');
    Route::post('users', [UserController::class, 'store'])->name('users.store');
    Route::get('users/{user}', [UserController::class, 'show'])->whereNumber('user')->name('users.show');
    Route::match(['put', 'patch'], 'users/{user}', [UserController::class, 'update'])->whereNumber('user')->name('users.update');
    Route::post('users/{user}/disable', [UserController::class, 'disable'])->whereNumber('user')->name('users.disable');
    Route::post('users/{user}/enable', [UserController::class, 'enable'])->whereNumber('user')->name('users.enable');
    Route::put('users/{user}/roles', [UserRoleController::class, 'update'])->whereNumber('user')->name('users.roles.update');

    Route::get('business', [BusinessProfileController::class, 'show'])->name('business.show');
    Route::match(['put', 'patch'], 'business', [BusinessProfileController::class, 'update'])->name('business.update');
    Route::get('business/logo', [BusinessProfileController::class, 'logo'])->name('business.logo');
    Route::post('business/logo', [BusinessProfileController::class, 'storeLogo'])->name('business.logo.store');
    Route::delete('business/logo', [BusinessProfileController::class, 'destroyLogo'])->name('business.logo.destroy');

    require __DIR__.'/modules.php';
});
