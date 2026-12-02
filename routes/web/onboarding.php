<?php

use App\Http\Controllers\Web\Onboarding\OwnerInvitationAcceptanceController;
use Illuminate\Support\Facades\Route;

Route::prefix('invitations')->name('onboarding.invitations.')->group(function (): void {
    Route::get('/{token}', [OwnerInvitationAcceptanceController::class, 'show'])->name('show');
    Route::post('/{token}', [OwnerInvitationAcceptanceController::class, 'store'])
        ->middleware('throttle:sensitive')
        ->name('store');
});
