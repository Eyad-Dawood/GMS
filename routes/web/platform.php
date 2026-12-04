<?php

use App\Enums\Auth\UserRole;
use App\Http\Controllers\Web\Platform\BillingAccountController;
use App\Http\Controllers\Web\Platform\BillingSettingsController;
use App\Http\Controllers\Web\Platform\GymController;
use App\Http\Controllers\Web\Platform\OwnerInvitationController;
use Illuminate\Support\Facades\Route;

Route::prefix('platform')
    ->name('platform.')
    ->middleware(['auth:web', UserRole::middleware(UserRole::SUPER_ADMIN)])
    ->group(function (): void {
        Route::get('/gyms', [GymController::class, 'index'])->name('gyms.index');

        Route::get('/billing-settings', [BillingSettingsController::class, 'edit'])->name('billing-settings.edit');
        Route::post('/billing-settings', [BillingSettingsController::class, 'update'])
            ->middleware('throttle:sensitive')
            ->name('billing-settings.update');

        Route::get('/billing-accounts/{billingAccount}', [BillingAccountController::class, 'show'])
            ->name('billing-accounts.show');
        Route::post('/billing-accounts/{billingAccount}/enterprise-price', [BillingAccountController::class, 'updateEnterprisePrice'])
            ->middleware('throttle:sensitive')
            ->name('billing-accounts.enterprise-price');
        Route::post('/billing-accounts/{billingAccount}/trial-tier', [BillingAccountController::class, 'updateTrialTier'])
            ->middleware('throttle:sensitive')
            ->name('billing-accounts.trial-tier');
        Route::post('/billing-accounts/{billingAccount}/schedule-tier', [BillingAccountController::class, 'scheduleTierChange'])
            ->middleware('throttle:sensitive')
            ->name('billing-accounts.schedule-tier');
        Route::delete('/billing-accounts/{billingAccount}/schedule-tier', [BillingAccountController::class, 'cancelScheduledTierChange'])
            ->middleware('throttle:sensitive')
            ->name('billing-accounts.cancel-schedule-tier');
        Route::post('/billing-accounts/{billingAccount}/payments', [BillingAccountController::class, 'confirmPayment'])
            ->middleware('throttle:sensitive')
            ->name('billing-accounts.payments.store');
        Route::post('/billing-accounts/{billingAccount}/failures', [BillingAccountController::class, 'recordPaymentFailure'])
            ->middleware('throttle:sensitive')
            ->name('billing-accounts.failures.store');
        Route::post('/billing-accounts/{billingAccount}/payments/{payment}/correct', [BillingAccountController::class, 'correctPayment'])
            ->middleware('throttle:sensitive')
            ->name('billing-accounts.payments.correct');
        Route::post('/billing-accounts/{billingAccount}/periods/{period}/revise', [BillingAccountController::class, 'revisePeriod'])
            ->middleware('throttle:sensitive')
            ->name('billing-accounts.periods.revise');

        Route::get('/invitations', [OwnerInvitationController::class, 'index'])->name('invitations.index');
        Route::post('/invitations', [OwnerInvitationController::class, 'store'])
            ->middleware('throttle:sensitive')
            ->name('invitations.store');
        Route::post('/invitations/{invitation}/reissue', [OwnerInvitationController::class, 'reissue'])
            ->middleware('throttle:sensitive')
            ->name('invitations.reissue');
    });
