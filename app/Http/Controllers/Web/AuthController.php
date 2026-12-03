<?php

namespace App\Http\Controllers\Web;

use App\Enums\Http\HttpStatus;
use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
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
        $rejectedForUnsupportedRole = false;

        $authenticated = $this->guard()->attemptWhen(
            $credentials,
            function (User $user) use (&$rejectedForUnsupportedRole): bool {
                if (! $user->role->canAccessWebPortal()) {
                    $rejectedForUnsupportedRole = true;

                    return false;
                }

                return true;
            },
            $remember
        );

        if (! $authenticated) {
            return back()
                ->withErrors([
                    'email' => $rejectedForUnsupportedRole
                        ? __('auth.unauthorized_access')
                        : __('auth.failed'),
                ])
                ->onlyInput('email');
        }

        $request->session()->regenerate();

        /** @var User $user */
        $user = $this->guard()->user();

        return redirect()->intended($this->defaultRedirectFor($user));
    }

    /**
     * Resolve the default post-login destination for the authenticated user's role.
     */
    protected function defaultRedirectFor(User $user): string
    {
        $routeName = $user->role->defaultWebRouteName();

        if ($routeName === null) {
            throw new BusinessException(__('auth.unauthorized_access'), HttpStatus::FORBIDDEN);
        }

        return route($routeName);
    }

    /**
     * Log the user out of the web session guard.
     */
    public function logout(Request $request): RedirectResponse
    {
        $this->guard()->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /**
     * Resolve the web session guard instance.
     */
    protected function guard(): SessionGuard
    {
        /** @var SessionGuard $guard */
        $guard = Auth::guard('web');

        return $guard;
    }
}
