<?php

use App\Http\Controllers\Api\AccessControl\UserController;
use App\Http\Controllers\Api\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Api\Auth\EmailVerificationController;
use App\Http\Controllers\Api\Auth\PasswordResetController;
use App\Http\Controllers\Api\Auth\ProfileController;
use App\Http\Controllers\Api\Auth\RegisteredUserController;
use App\Http\Controllers\Api\Auth\TokenController;
use Illuminate\Support\Facades\Route;

Route::name('api.')->group(function (): void {
    Route::prefix('auth')->name('auth.')->group(function (): void {
        Route::post('register', [RegisteredUserController::class, 'store'])
            ->middleware('throttle:6,1')
            ->name('register');

        Route::post('login', [AuthenticatedSessionController::class, 'login'])
            ->name('login');

        Route::post('forgot-password', [PasswordResetController::class, 'sendResetLink'])
            ->middleware('throttle:6,1')
            ->name('password.email');

        Route::post('reset-password', [PasswordResetController::class, 'reset'])
            ->middleware('throttle:6,1')
            ->name('password.reset');

        Route::middleware('auth:sanctum')->group(function (): void {
            Route::get('me', [AuthenticatedSessionController::class, 'me'])->name('me');
            Route::post('logout', [AuthenticatedSessionController::class, 'logout'])->name('logout');
            Route::post('logout-all', [AuthenticatedSessionController::class, 'logoutAll'])->name('logout-all');

            Route::get('tokens', [TokenController::class, 'index'])->name('tokens.index');
            Route::delete('tokens/{tokenId}', [TokenController::class, 'destroy'])
                ->whereNumber('tokenId')
                ->name('tokens.destroy');

            Route::post('email/verification-notification', [EmailVerificationController::class, 'send'])
                ->middleware('throttle:6,1')
                ->name('verification.send');

            Route::get('email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
                ->middleware(['signed', 'throttle:6,1'])
                ->name('verification.verify');

            Route::patch('profile', [ProfileController::class, 'update'])->name('profile.update');
            Route::put('password', [ProfileController::class, 'updatePassword'])
                ->middleware('throttle:6,1')
                ->name('password.update');
            Route::delete('profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
        });
    });

    Route::get('user', [AuthenticatedSessionController::class, 'me'])
        ->middleware('auth:sanctum')
        ->name('user');

    Route::middleware(['auth:sanctum', 'can:manage.access'])->prefix('users')->name('users.')->group(function (): void {
        Route::get('/', [UserController::class, 'index'])->name('index');
        Route::post('/', [UserController::class, 'store'])->name('store');
        Route::get('{user}', [UserController::class, 'show'])->whereNumber('user')->name('show');
        Route::match(['put', 'patch'], '{user}', [UserController::class, 'update'])->whereNumber('user')->name('update');
        Route::delete('{user}', [UserController::class, 'destroy'])->whereNumber('user')->name('destroy');
    });

    require __DIR__.'/dining.php';
});
