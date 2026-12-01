<?php

use App\Http\Controllers\Api\AccessControl\PermissionController;
use App\Http\Controllers\Api\AccessControl\RoleController;
use App\Http\Controllers\Api\AccessControl\UserController;
use App\Http\Controllers\Api\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Api\Auth\EmailVerificationController;
use App\Http\Controllers\Api\Auth\PasswordResetController;
use App\Http\Controllers\Api\Auth\ProfileController;
use App\Http\Controllers\Api\Auth\RegisteredUserController;
use App\Http\Controllers\Api\Auth\TokenController;
use App\Http\Middleware\EnsureUserCanSignIn;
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

        Route::middleware(['auth:sanctum', EnsureUserCanSignIn::class])->group(function (): void {
            Route::get('me', [AuthenticatedSessionController::class, 'me'])->name('me');
            Route::post('logout', [AuthenticatedSessionController::class, 'logout'])->name('logout');
            Route::post('logout-all', [AuthenticatedSessionController::class, 'logoutAll'])->name('logout-all');

            Route::post('email/verification-notification', [EmailVerificationController::class, 'send'])
                ->middleware('throttle:6,1')
                ->name('verification.send');

            Route::get('email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
                ->middleware(['signed', 'throttle:6,1'])
                ->name('verification.verify');

            Route::patch('profile', [ProfileController::class, 'update'])->name('profile.update');

            Route::middleware('verified')->group(function (): void {
                Route::get('tokens', [TokenController::class, 'index'])->name('tokens.index');
                Route::delete('tokens/{tokenId}', [TokenController::class, 'destroy'])
                    ->whereNumber('tokenId')
                    ->name('tokens.destroy');

                Route::put('password', [ProfileController::class, 'updatePassword'])
                    ->middleware('throttle:6,1')
                    ->name('password.update');
                Route::delete('profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
            });
        });
    });

    Route::get('user', [AuthenticatedSessionController::class, 'me'])
        ->middleware(['auth:sanctum', EnsureUserCanSignIn::class])
        ->name('user');

    Route::middleware(['auth:sanctum', EnsureUserCanSignIn::class, 'verified', 'can:manage.access'])->group(function (): void {
        Route::prefix('users')->name('users.')->group(function (): void {
            Route::get('/', [UserController::class, 'index'])->name('index');
            Route::post('/', [UserController::class, 'store'])->name('store');
            Route::get('{user}', [UserController::class, 'show'])->whereNumber('user')->name('show');
            Route::match(['put', 'patch'], '{user}', [UserController::class, 'update'])->whereNumber('user')->name('update');
            Route::delete('{user}', [UserController::class, 'destroy'])->whereNumber('user')->name('destroy');
        });

        Route::prefix('roles')->name('roles.')->group(function (): void {
            Route::get('/', [RoleController::class, 'index'])->name('index');
            Route::post('/', [RoleController::class, 'store'])->name('store');
            Route::get('{role}', [RoleController::class, 'show'])->whereNumber('role')->name('show');
            Route::match(['put', 'patch'], '{role}', [RoleController::class, 'update'])->whereNumber('role')->name('update');
            Route::delete('{role}', [RoleController::class, 'destroy'])->whereNumber('role')->name('destroy');
        });

        Route::prefix('permissions')->name('permissions.')->group(function (): void {
            Route::get('/', [PermissionController::class, 'index'])->name('index');
            Route::post('/', [PermissionController::class, 'store'])->name('store');
            Route::get('{permission}', [PermissionController::class, 'show'])->whereNumber('permission')->name('show');
            Route::match(['put', 'patch'], '{permission}', [PermissionController::class, 'update'])->whereNumber('permission')->name('update');
            Route::delete('{permission}', [PermissionController::class, 'destroy'])->whereNumber('permission')->name('destroy');
        });
    });

    require __DIR__.'/dining.php';
});
