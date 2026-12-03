<?php

use App\Enums\Auth\UserRole;
use App\Http\Controllers\Api\Auth\EmailVerificationController;
use App\Http\Controllers\Api\Auth\PasswordResetController;
use App\Http\Controllers\Api\Auth\RegistrationController;
use App\Http\Controllers\Api\Auth\SessionController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function () {
    Route::post('login', [SessionController::class, 'login'])->middleware('throttle:sensitive');
    Route::post('refresh', [SessionController::class, 'refresh'])->middleware('throttle:auth_refresh');

    Route::prefix('email')->group(function () {
        Route::post('verify', [EmailVerificationController::class, 'verify'])->middleware('throttle:sensitive');
        Route::post('resend', [EmailVerificationController::class, 'resend'])->middleware('throttle:otp_resend');
    });

    Route::prefix('password')->group(function () {
        Route::post('forgot', [PasswordResetController::class, 'forgot'])->middleware('throttle:otp_resend');
        Route::post('reset', [PasswordResetController::class, 'reset'])->middleware('throttle:sensitive');
    });

    Route::middleware('auth:api')->group(function () {
        Route::get('me', [SessionController::class, 'me']);
        Route::post('logout', [SessionController::class, 'logout']);

        Route::middleware(UserRole::middleware(UserRole::SUPER_ADMIN))->group(function () {
            Route::post('register-admin', [RegistrationController::class, 'registerAdmin'])->middleware('throttle:sensitive');
        });
    });
});
