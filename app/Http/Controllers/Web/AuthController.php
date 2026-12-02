<?php

namespace App\Http\Controllers\Web;

use App\Enums\Auth\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthController extends Controller
{
    /**
     * Display the browser login form.
     */
    public function showLoginForm(): View
    {
        return view('auth.login');
    }

    /**
     * Authenticate a user into the web session guard.
     */
    public function login(LoginRequest $request): RedirectResponse
    {
        $credentials = $request->safe()->only(['email', 'password']);
        $remember = $request->boolean('remember');

        if (! Auth::guard('web')->attempt($credentials, $remember)) {
            return back()
                ->withErrors(['email' => __('auth.failed')])
                ->onlyInput('email');
        }

        $request->session()->regenerate();

        /** @var User $user */
        $user = Auth::guard('web')->user();

        return redirect()->intended($this->defaultRedirectFor($user));
    }

    /**
     * Resolve the default post-login destination for the authenticated user's role.
     */
    protected function defaultRedirectFor(User $user): string
    {
        return match ($user->role) {
            UserRole::SUPER_ADMIN => route('platform.gyms.index'),
            UserRole::OWNER => route('owner.dashboard'),
            default => '/'.ltrim((string) config('pulse.path', 'pulse'), '/'),
        };
    }

    /**
     * Log the user out of the web session guard.
     */
    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
