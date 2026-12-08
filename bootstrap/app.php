<?php

use App\Http\Middleware\EnsureFeatureEnabled;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\SetCurrentBusiness;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'tenant' => SetCurrentBusiness::class,
            'super_admin' => EnsureSuperAdmin::class,
            'feature' => EnsureFeatureEnabled::class,
        ]);

        $middleware->throttleApi();

        // The platform dashboard is a web page: guests go to its sign-in page,
        // and signed-in people skip it. API requests still get a 401 as JSON.
        $middleware->redirectGuestsTo(fn (Request $request) => route('platform.login'));
        $middleware->redirectUsersTo(fn (Request $request) => route('platform.dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Never flash a typed password back into the session, including the
        // first admin's password nested in the add-business form.
        $exceptions->dontFlash(['admin.password']);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
