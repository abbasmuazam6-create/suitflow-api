<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\LoginRequest;
use App\Services\AuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

/**
 * Sign-in for the platform dashboard. Only the super admin can use it; business
 * staff sign in through the mobile app.
 */
class LoginController extends Controller
{
    public function __construct(private readonly AuthService $auth) {}

    public function show(): View
    {
        return view('platform.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $user = $this->auth->findUser($request->validated('login'));

        // One message for an unknown account, a wrong password and a business
        // user, so the page does not reveal which accounts exist.
        if ($user === null || ! $user->is_super_admin || ! Hash::check($request->validated('password'), $user->password)) {
            return back()
                ->withErrors(['login' => 'These credentials do not match our records.'])
                ->onlyInput('login');
        }

        if (! $user->is_active) {
            return back()
                ->withErrors(['login' => 'This account has been disabled.'])
                ->onlyInput('login');
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return redirect()->intended(route('platform.dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('platform.login');
    }
}
