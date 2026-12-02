<?php

use App\Enums\Auth\UserRole;
use App\Http\Controllers\Web\Owner\GymDashboardController;
use Illuminate\Support\Facades\Route;

Route::prefix('owner')
    ->name('owner.')
    ->middleware(['auth:web', UserRole::middleware(UserRole::OWNER), 'tenant'])
    ->group(function (): void {
        Route::get('/dashboard', [GymDashboardController::class, 'redirectToGym'])->name('dashboard');
        Route::get('/gyms/{gym}', [GymDashboardController::class, 'show'])->name('gyms.show');
    });
