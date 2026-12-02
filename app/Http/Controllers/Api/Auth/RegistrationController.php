<?php

namespace App\Http\Controllers\Api\Auth;

use App\Enums\Auth\OtpPurpose;
use App\Enums\Auth\UserRole;
use App\Enums\Http\HttpStatus;
use App\Http\Controllers\Api\Auth\Concerns\InteractsWithJwt;
use App\Http\Controllers\Api\Concerns\RespondsWithApi;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Auth\OtpService;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;

#[Group('Auth')]
class RegistrationController extends Controller
{
    use InteractsWithJwt;
    use RespondsWithApi;

    public function __construct(protected OtpService $otpService) {}

    /**
     * Register a new admin user.
     */
    public function registerAdmin(RegisterRequest $request): JsonResponse
    {
        return $this->register($request, UserRole::ADMIN);
    }

    /**
     * Create a new user with the specified role, dispatch email verification OTP, and optionally issue a JWT.
     */
    protected function register(RegisterRequest $request, UserRole $role): JsonResponse
    {
        $validatedData = $request->validated();

        $user = User::create([
            'name' => $validatedData['name'],
            'email' => $validatedData['email'],
            'password' => $validatedData['password'],
            'role' => $role,
        ]);

        $this->otpService->send($user, OtpPurpose::EMAIL_VERIFICATION);

        if (! config('auth.allow_unverified_login') && ! $user->hasVerifiedEmail()) {
            return $this->respondDataWithMessage(
                new UserResource($user),
                __('auth.verification_otp_sent'),
                HttpStatus::CREATED,
            );
        }

        $guard = $this->guard();
        $token = $guard->login($user);

        return $this->respondWithToken($token, $guard->user(), HttpStatus::CREATED);
    }
}
