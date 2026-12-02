<?php

use App\Http\Controllers\Platform\BusinessController;
use App\Http\Controllers\Platform\DashboardController;
use App\Http\Controllers\Platform\LoginController;
use App\Http\Controllers\Platform\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Platform dashboard (super admin)
|--------------------------------------------------------------------------
|
| A server-rendered web dashboard at /admin where the platform super admin adds
| businesses and manages their users. It signs in with a normal session; the
| mobile app and the JSON API (/api/v1) are separate and use tokens.
|
*/

Route::redirect('/', '/admin');

Route::prefix('admin')->name('platform.')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('login', [LoginController::class, 'show'])->name('login');
        Route::post('login', [LoginController::class, 'store'])
            ->middleware('throttle:platform-login')
            ->name('login.store');
    });

    Route::middleware(['auth', 'super_admin'])->group(function () {
        Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

        Route::get('/', DashboardController::class)->name('dashboard');

        Route::get('businesses', [BusinessController::class, 'index'])->name('businesses.index');
        Route::get('businesses/create', [BusinessController::class, 'create'])->name('businesses.create');
        Route::post('businesses', [BusinessController::class, 'store'])->name('businesses.store');
        Route::get('businesses/{business}/edit', [BusinessController::class, 'edit'])->whereNumber('business')->name('businesses.edit');
        Route::put('businesses/{business}', [BusinessController::class, 'update'])->whereNumber('business')->name('businesses.update');
        Route::post('businesses/{business}/suspend', [BusinessController::class, 'suspend'])->whereNumber('business')->name('businesses.suspend');
        Route::post('businesses/{business}/activate', [BusinessController::class, 'activate'])->whereNumber('business')->name('businesses.activate');

        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::get('users/create', [UserController::class, 'create'])->name('users.create');
        Route::post('users', [UserController::class, 'store'])->name('users.store');
        Route::get('users/{user}/edit', [UserController::class, 'edit'])->whereNumber('user')->name('users.edit');
        Route::put('users/{user}', [UserController::class, 'update'])->whereNumber('user')->name('users.update');
        Route::post('users/{user}/disable', [UserController::class, 'disable'])->whereNumber('user')->name('users.disable');
        Route::post('users/{user}/enable', [UserController::class, 'enable'])->whereNumber('user')->name('users.enable');
        Route::put('users/{user}/business', [UserController::class, 'move'])->whereNumber('user')->name('users.move');
    });
});
