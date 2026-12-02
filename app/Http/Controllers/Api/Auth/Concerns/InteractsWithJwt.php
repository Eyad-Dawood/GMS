<?php

namespace App\Http\Controllers\Api\Auth\Concerns;

use App\Enums\Http\HttpStatus;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use PHPOpenSourceSaver\JWTAuth\JWTGuard;

trait InteractsWithJwt
{
    /**
     * Resolve the API JWT guard instance.
     */
    protected function guard(): JWTGuard
    {
        /** @var JWTGuard $guard */
        $guard = Auth::guard('api');

        return $guard;
    }

    /**
     * Format the token and user response structure.
     */
    protected function respondWithToken(string $token, ?User $user, HttpStatus $status = HttpStatus::OK): JsonResponse
    {
        return response()->json([
            'access_token' => $token,
            'token_type' => 'bearer',
            'expires_in' => $this->guard()->factory()->getTTL() * 60,
            'user' => $user ? new UserResource($user) : null,
        ], $status->value);
    }
}
