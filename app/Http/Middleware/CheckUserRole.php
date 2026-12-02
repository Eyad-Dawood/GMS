<?php

namespace App\Http\Middleware;

use App\Enums\Http\HttpStatus;
use App\Exceptions\BusinessException;
use BackedEnum;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckUserRole
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $roles): Response
    {
        $user = $request->user();
        $roleArray = explode('|', $roles);
        $userRole = $user?->role instanceof BackedEnum ? $user->role->value : $user?->role;

        if (! $user || ! in_array($userRole, $roleArray, true)) {
            if ($request->is('api/*') || $request->expectsJson()) {
                throw new BusinessException(__('auth.unauthorized_access'), HttpStatus::FORBIDDEN);
            }

            abort(HttpStatus::FORBIDDEN->value, __('auth.unauthorized_access'));
        }

        return $next($request);
    }
}
