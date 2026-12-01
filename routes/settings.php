<?php

use App\Http\Controllers\Web\Settings\ApiTokenController;
use App\Http\Controllers\Web\Settings\ProfileController;
use App\Http\Controllers\Web\Settings\SecurityController;
use App\Http\Middleware\EnsureUserCanSignIn;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', EnsureUserCanSignIn::class])->group(function () {
    Route::redirect('settings', '/profile');
    Route::redirect('settings/profile', '/profile');

    Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', EnsureUserCanSignIn::class, 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::redirect('settings/security', '/profile')
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::post('settings/tokens', [ApiTokenController::class, 'store'])->name('settings.tokens.store');
    Route::delete('settings/tokens/{tokenId}', [ApiTokenController::class, 'destroy'])
        ->whereNumber('tokenId')
        ->name('settings.tokens.destroy');
    Route::delete('settings/tokens', [ApiTokenController::class, 'destroyAll'])->name('settings.tokens.destroy-all');

    Route::redirect('settings/appearance', '/profile')->name('appearance.edit');
});
