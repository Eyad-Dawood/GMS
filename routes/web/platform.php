<?php

use App\Enums\Auth\UserRole;
use App\Http\Controllers\Web\Platform\GymController;
use App\Http\Controllers\Web\Platform\OwnerInvitationController;
use Illuminate\Support\Facades\Route;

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
