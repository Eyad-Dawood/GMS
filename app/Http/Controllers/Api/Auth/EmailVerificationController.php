<?php

namespace App\Http\Controllers\Api\Auth;

use App\Enums\Auth\OtpPurpose;
use App\Enums\Http\HttpStatus;
use App\Exceptions\BusinessException;
use App\Http\Controllers\Api\Concerns\RespondsWithApi;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Auth\ResendVerificationOtpRequest;
use App\Http\Requests\Api\Auth\VerifyEmailRequest;
use App\Models\User;
use App\Services\Auth\OtpService;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

#[Group('Auth')]
class EmailVerificationController extends Controller
{
    use RespondsWithApi;

    public function __construct(protected OtpService $otpService) {}

    /**
     * Verify a user's email address using a 6-digit OTP code.
     */
    public function verify(VerifyEmailRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = User::where('email', $validated['email'])->first();

        if ($user && $user->hasVerifiedEmail()) {
            throw new BusinessException(__('auth.email_already_verified'), HttpStatus::BAD_REQUEST);
        }

        if (! $user) {
            $this->otpService->rejectUnknownUserWithConstantTime($validated['code']);
        }

        DB::transaction(function () use ($user, $validated): void {
            $this->otpService->verify($user, OtpPurpose::EMAIL_VERIFICATION, $validated['code']);
            $user->markEmailAsVerified();
        });

        return $this->respondMessage(__('auth.email_verified_successfully'));
    }

    /**
     * Resend an email verification OTP code.
     */
    public function resend(ResendVerificationOtpRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = User::where('email', $validated['email'])->first();

        if ($user && $user->hasVerifiedEmail()) {
            throw new BusinessException(__('auth.email_already_verified'), HttpStatus::BAD_REQUEST);
        }

        if ($user) {
            $this->otpService->send($user, OtpPurpose::EMAIL_VERIFICATION);
        }

        return $this->respondMessage(__('auth.verification_otp_sent'));
    }
}
