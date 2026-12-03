<?php

namespace App\Http\Controllers\Api\Auth;

use App\Enums\Auth\OtpPurpose;
use App\Http\Controllers\Api\Concerns\RespondsWithApi;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Auth\ForgotPasswordRequest;
use App\Http\Requests\Api\Auth\ResetPasswordRequest;
use App\Models\User;
use App\Services\Auth\OtpService;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;

#[Group('Auth')]
class PasswordResetController extends Controller
{
    use RespondsWithApi;

    public function __construct(protected OtpService $otpService) {}

    /**
     * Send a password reset OTP code to the user's email if found.
     */
    public function forgot(ForgotPasswordRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = User::where('email', $validated['email'])->first();

        if ($user) {
            $this->otpService->send($user, OtpPurpose::PASSWORD_RESET);
        }

        return $this->respondMessage(__('auth.password_reset_otp_sent'));
    }

    /**
     * Reset a user's password using a valid 6-digit OTP code.
     */
    public function reset(ResetPasswordRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $user = User::where('email', $validated['email'])->first();

        $this->otpService->verifyAndExecute(
            $user,
            OtpPurpose::PASSWORD_RESET,
            $validated['code'],
            function (User $verifiedUser) use ($validated): void {
                $verifiedUser->update([
                    'password' => $validated['password'],
                ]);
            }
        );

        return $this->respondMessage(__('auth.password_reset_successfully'));
    }
}
