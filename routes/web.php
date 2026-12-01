<?php

use App\Http\Controllers\Web\AccessControl\PermissionController;
use App\Http\Controllers\Web\AccessControl\RoleController;
use App\Http\Controllers\Web\AccessControl\UserController;
use App\Http\Controllers\Web\Dining\AttendanceController;
use App\Http\Controllers\Web\Dining\CashController;
use App\Http\Controllers\Web\Dining\DashboardController;
use App\Http\Controllers\Web\Dining\DiningSettingsController;
use App\Http\Controllers\Web\Dining\PensionerController;
use App\Http\Controllers\Web\Dining\ReportController;
use App\Http\Middleware\AuthorizeDining;
use App\Http\Middleware\EnsureUserCanSignIn;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', EnsureUserCanSignIn::class, 'verified'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::prefix('dining')->name('dining.')->group(function () {
        Route::prefix('pensioners')->name('pensioners.')->group(function () {
            Route::get('/', [PensionerController::class, 'index'])
                ->middleware(AuthorizeDining::class.':pensioners.view,pensioners.manage,pensioners.search')
                ->name('index');
            Route::post('/', [PensionerController::class, 'store'])
                ->middleware(AuthorizeDining::class.':pensioners.create,pensioners.manage')
                ->name('store');
            Route::get('{pensioner}', [PensionerController::class, 'show'])
                ->whereNumber('pensioner')
                ->middleware(AuthorizeDining::class.':pensioners.view,pensioners.manage')
                ->name('show');
            Route::patch('{pensioner}', [PensionerController::class, 'update'])
                ->whereNumber('pensioner')
                ->middleware(AuthorizeDining::class.':pensioners.update,pensioners.manage')
                ->name('update');
            Route::patch('{pensioner}/status', [PensionerController::class, 'status'])
                ->whereNumber('pensioner')
                ->middleware(AuthorizeDining::class.':pensioners.update,pensioners.manage')
                ->name('status');
            Route::patch('{pensioner}/fingerprint', [PensionerController::class, 'fingerprint'])
                ->whereNumber('pensioner')
                ->middleware(AuthorizeDining::class.':biometrics.enroll')
                ->name('fingerprint');
        });

        Route::prefix('attendances')->name('attendances.')->group(function () {
            Route::get('/', [AttendanceController::class, 'index'])
                ->middleware(AuthorizeDining::class.':attendance.register,consumptions.view,payments.view')
                ->name('index');
            Route::get('lookup', [AttendanceController::class, 'lookup'])
                ->middleware(AuthorizeDining::class.':attendance.register')
                ->name('lookup');
            Route::get('history-pensioners', [AttendanceController::class, 'historyPensioners'])
                ->middleware(AuthorizeDining::class.':consumptions.view,payments.view')
                ->name('history-pensioners');
            Route::post('/', [AttendanceController::class, 'store'])
                ->middleware(AuthorizeDining::class.':attendance.register')
                ->name('store');
        });

        Route::prefix('cash')->name('cash.')->group(function () {
            Route::get('/', [CashController::class, 'index'])
                ->middleware(AuthorizeDining::class.':cash.view,cash.manage')
                ->name('index');
            Route::patch('ticket-value', [CashController::class, 'ticketValue'])
                ->middleware(AuthorizeDining::class.':cash.manage')
                ->name('ticket-value');
            Route::middleware(AuthorizeDining::class.':cash.operate,cash.manage')->group(function () {
                Route::post('open', [CashController::class, 'open'])->name('open');
                Route::post('audit', [CashController::class, 'audit'])->name('audit');
                Route::post('close', [CashController::class, 'close'])->name('close');
            });
        });

        Route::get('reports', [ReportController::class, 'index'])
            ->middleware(AuthorizeDining::class.':reports.view')
            ->name('reports.index');

        Route::middleware(AuthorizeDining::class.':settings.manage')->group(function () {
            Route::get('settings', [DiningSettingsController::class, 'edit'])->name('settings.edit');
            Route::patch('settings', [DiningSettingsController::class, 'update'])->name('settings.update');
        });
    });

    Route::middleware('can:manage.access')->group(function () {
        Route::redirect('access-control', '/access-control/users')->name('access-control');

        Route::prefix('access-control')->name('access-control.')->group(function () {
            Route::get('users', [UserController::class, 'index'])->name('users');
            Route::post('users', [UserController::class, 'store'])->name('users.store');
            Route::put('users/{user}', [UserController::class, 'update'])->whereNumber('user')->name('users.update');
            Route::delete('users/{user}', [UserController::class, 'destroy'])->whereNumber('user')->name('users.destroy');

            Route::get('roles', [RoleController::class, 'index'])->name('roles');
            Route::post('roles', [RoleController::class, 'store'])->name('roles.store');
            Route::put('roles/{role}', [RoleController::class, 'update'])->whereNumber('role')->name('roles.update');
            Route::delete('roles/{role}', [RoleController::class, 'destroy'])->whereNumber('role')->name('roles.destroy');

            Route::get('permissions', [PermissionController::class, 'index'])->name('permissions');
            Route::post('permissions', [PermissionController::class, 'store'])->name('permissions.store');
            Route::put('permissions/{permission}', [PermissionController::class, 'update'])->whereNumber('permission')->name('permissions.update');
            Route::delete('permissions/{permission}', [PermissionController::class, 'destroy'])->whereNumber('permission')->name('permissions.destroy');
        });
    });
});

require __DIR__.'/settings.php';

Route::fallback(fn () => abort(404));
