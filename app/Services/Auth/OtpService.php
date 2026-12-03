<?php

namespace App\Services\Auth;

use App\Enums\Auth\OtpPurpose;
use App\Enums\Http\HttpStatus;
use App\Exceptions\BusinessException;
use App\Models\OtpCode;
use App\Models\User;
use App\Notifications\Auth\SendOtpNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class OtpService
{
    /**
     * Generate a new 6-digit OTP for the given user and purpose, invalidating previous unused codes.
     */
    public function generate(User $user, OtpPurpose $purpose): string
    {
        $plainCode = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expiresInMinutes = (int) config('auth.otp.expires_in', 10);

        DB::transaction(function () use ($user, $purpose, $plainCode, $expiresInMinutes): void {
            $user->otpCodes()
                ->where('purpose', $purpose->value)
                ->whereNull('used_at')
                ->delete();

            $user->otpCodes()->create([
                'purpose' => $purpose->value,
                'code' => Hash::make($plainCode),
                'expires_at' => now()->addMinutes($expiresInMinutes),
            ]);
        });

        return $plainCode;
    }

    /**
     * Generate and send an OTP notification to the user.
     */
    public function send(User $user, OtpPurpose $purpose): void
    {
        $code = $this->generate($user, $purpose);

        $user->notify(new SendOtpNotification($code, $purpose));
    }

    /**
     * Verify a 6-digit OTP for the given user and purpose and mark it as used.
     *
     * @throws BusinessException
     */
    public function verify(User $user, OtpPurpose $purpose, string $code): void
    {
        /** @var OtpCode|null $otp */
        $otp = $user->otpCodes()
            ->where('purpose', $purpose->value)
            ->whereNull('used_at')
            ->latest('id')
            ->first();

        if (! $otp || ! Hash::check($code, $otp->code)) {
            throw new BusinessException(__('auth.invalid_otp'), HttpStatus::UNPROCESSABLE_ENTITY);
        }

        if ($otp->isExpired()) {
            throw new BusinessException(__('auth.otp_expired'), HttpStatus::UNPROCESSABLE_ENTITY);
        }

        $otp->update(['used_at' => now()]);
    }

    /**
     * Verify an OTP for a possibly-unknown user and execute the follow-up mutation atomically.
     *
     * @param  callable(User): void  $afterVerify
     *
     * @throws BusinessException
     */
    public function verifyAndExecute(?User $user, OtpPurpose $purpose, string $code, callable $afterVerify): void
    {
        if (! $user) {
            $this->rejectUnknownUserWithConstantTime($code);
        }

        DB::transaction(function () use ($user, $purpose, $code, $afterVerify): void {
            $this->verify($user, $purpose, $code);
            $afterVerify($user);
        });
    }

    /**
     * Guard against timing-based email enumeration so response time matches a wrong OTP.
     *
     * @throws BusinessException
     */
    public function rejectUnknownUserWithConstantTime(string $code): never
    {
        Hash::check($code, '$2y$12$000000000000000000000u0000000000000000000000000000000');

        throw new BusinessException(__('auth.invalid_otp'), HttpStatus::UNPROCESSABLE_ENTITY);
    }
}
