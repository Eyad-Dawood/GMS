<?php

namespace App\Http\Controllers\Api\Auth;

use App\Enums\Http\HttpStatus;
use App\Exceptions\BusinessException;
use App\Http\Controllers\Api\Auth\Concerns\InteractsWithJwt;
use App\Http\Controllers\Api\Concerns\RespondsWithApi;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;

#[Group('Auth')]
class SessionController extends Controller
{
    use InteractsWithJwt;
    use RespondsWithApi;

    /**
     * Authenticate a user and issue a JWT access token.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $credentials = $request->validated();
        $guard = $this->guard();

        if (! $guard->validate($credentials)) {
            throw new BusinessException(__('auth.invalid_credentials'), HttpStatus::UNAUTHORIZED);
        }

        /** @var User $user */
        $user = $guard->getLastAttempted();

        if (! config('auth.allow_unverified_login') && ! $user->hasVerifiedEmail()) {
            throw new BusinessException(__('auth.email_not_verified'), HttpStatus::FORBIDDEN);
        }

        $token = $guard->login($user);

        return $this->respondWithToken($token, $guard->user());
    }

    /**
     * Return the currently authenticated user.
     */
    public function me(): JsonResponse
    {
        return $this->respondData(new UserResource($this->guard()->user()));
    }

    /**
     * Refresh the current JWT access token.
     */
    public function refresh(): JsonResponse
    {
        $guard = $this->guard();
        $token = $guard->refresh();
        $user = $guard->user();

        if (! $user) {
            throw new BusinessException(__('auth.unauthenticated'), HttpStatus::UNAUTHORIZED);
        }

        return $this->respondWithToken($token, $user);
    }

    /**
     * Invalidate the current JWT access token.
     */
    public function logout(): JsonResponse
    {
        $this->guard()->logout();

        return $this->respondMessage(__('auth.successfully_logged_out'));
    }
}
