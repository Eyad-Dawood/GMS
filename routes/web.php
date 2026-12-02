<?php

use App\Enums\Auth\UserRole;
use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\Onboarding\OwnerInvitationAcceptanceController;
use App\Http\Controllers\Web\Owner\GymDashboardController;
use App\Http\Controllers\Web\Platform\GymController;
use App\Http\Controllers\Web\Platform\OwnerInvitationController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest:web')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:sensitive')
        ->name('login.attempt');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth:web')
    ->name('logout');

Route::prefix('invitations')->name('onboarding.invitations.')->group(function (): void {
    Route::get('/{token}', [OwnerInvitationAcceptanceController::class, 'show'])->name('show');
    Route::post('/{token}', [OwnerInvitationAcceptanceController::class, 'store'])
        ->middleware('throttle:sensitive')
        ->name('store');
});

Route::prefix('platform')
    ->name('platform.')
    ->middleware(['auth:web', UserRole::middleware(UserRole::SUPER_ADMIN)])
    ->group(function (): void {
        Route::get('/gyms', [GymController::class, 'index'])->name('gyms.index');
        Route::get('/invitations', [OwnerInvitationController::class, 'index'])->name('invitations.index');
        Route::post('/invitations', [OwnerInvitationController::class, 'store'])
            ->middleware('throttle:sensitive')
            ->name('invitations.store');
        Route::post('/invitations/{invitation}/reissue', [OwnerInvitationController::class, 'reissue'])
            ->middleware('throttle:sensitive')
            ->name('invitations.reissue');
    });

Route::prefix('owner')
    ->name('owner.')
    ->middleware(['auth:web', UserRole::middleware(UserRole::OWNER), 'tenant'])
    ->group(function (): void {
        Route::get('/dashboard', [GymDashboardController::class, 'redirectToGym'])->name('dashboard');
        Route::get('/gyms/{gym}', [GymDashboardController::class, 'show'])->name('gyms.show');
    });
