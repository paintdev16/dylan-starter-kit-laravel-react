<?php

use App\Http\Controllers\Api\Dining\AttendanceController;
use App\Http\Controllers\Api\Dining\CashController;
use App\Http\Controllers\Api\Dining\DiningSettingsController;
use App\Http\Controllers\Api\Dining\PensionerController;
use App\Http\Controllers\Api\Dining\ReportController;
use App\Http\Controllers\Api\Dining\SpecialDishController;
use App\Http\Controllers\Api\Dining\SyncVersionsController;
use App\Http\Middleware\AuthorizeDining;
use App\Http\Middleware\EnsureUserCanSignIn;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', EnsureUserCanSignIn::class, 'verified'])->group(function (): void {
    Route::get('sync/versions', SyncVersionsController::class)->name('sync.versions');

    Route::prefix('pensioners')->name('pensioners.')->group(function (): void {
        Route::get('/', [PensionerController::class, 'index'])
            ->middleware(AuthorizeDining::class.':pensioners.view,pensioners.manage,pensioners.search,attendance.register')->name('index');
        Route::post('/', [PensionerController::class, 'store'])
            ->middleware(AuthorizeDining::class.':pensioners.create,pensioners.manage')->name('store');
        Route::get('/{pensioner}', [PensionerController::class, 'show'])->whereNumber('pensioner')
            ->middleware(AuthorizeDining::class.':pensioners.view,pensioners.manage')->name('show');
        Route::patch('/{pensioner}', [PensionerController::class, 'update'])->whereNumber('pensioner')
            ->middleware(AuthorizeDining::class.':pensioners.update,pensioners.manage')->name('update');
        Route::patch('/{pensioner}/status', [PensionerController::class, 'status'])->whereNumber('pensioner')
            ->middleware(AuthorizeDining::class.':pensioners.update,pensioners.manage')->name('status');
        Route::patch('/{pensioner}/fingerprint', [PensionerController::class, 'fingerprint'])->whereNumber('pensioner')
            ->middleware(AuthorizeDining::class.':biometrics.enroll')->name('fingerprint');
    });

    Route::get('identification/pensioners/{pensioner}', [PensionerController::class, 'identified'])
        ->whereNumber('pensioner')
        ->middleware(AuthorizeDining::class.':identification.use')->name('identification.pensioners.show');

    Route::get('attendance/context', [AttendanceController::class, 'context'])
        ->middleware(AuthorizeDining::class.':attendance.register')->name('attendance.context');

    Route::prefix('attendances')->name('attendances.')->group(function (): void {
        Route::get('/', [AttendanceController::class, 'index'])
            ->middleware(AuthorizeDining::class.':consumptions.view,payments.view')->name('index');
        Route::post('/', [AttendanceController::class, 'store'])
            ->middleware(AuthorizeDining::class.':attendance.register')->name('store');
        Route::get('/by-key/{key}', [AttendanceController::class, 'byKey'])
            ->middleware(AuthorizeDining::class.':attendance.register')->name('by-key');
    });

    Route::prefix('cash')->name('cash.')->group(function (): void {
        Route::middleware(AuthorizeDining::class.':cash.view,cash.manage')->group(function (): void {
            Route::get('/', [CashController::class, 'index'])->name('index');
            Route::get('/movements/{id}', [CashController::class, 'movement'])->where('id', '(?:MOV-)?[0-9]+')->name('movements.show');
        });

        Route::patch('/ticket-value', [CashController::class, 'ticketValue'])
            ->middleware(AuthorizeDining::class.':cash.manage')->name('ticket-value');

        Route::middleware(AuthorizeDining::class.':cash.operate,cash.manage')->group(function (): void {
            Route::post('/open', [CashController::class, 'open'])->name('open');
            Route::post('/audit', [CashController::class, 'audit'])->name('audit');
            Route::post('/close', [CashController::class, 'close'])->name('close');
        });
    });

    Route::middleware(AuthorizeDining::class.':settings.manage')->group(function (): void {
        Route::get('dining/settings', [DiningSettingsController::class, 'show'])->name('dining.settings.show');
        Route::patch('dining/settings', [DiningSettingsController::class, 'update'])->name('dining.settings.update');
    });

    Route::prefix('special-dishes')->name('special-dishes.')->group(function (): void {
        Route::get('/', [SpecialDishController::class, 'index'])
            ->middleware(AuthorizeDining::class.':settings.manage,attendance.register')->name('index');

        Route::middleware(AuthorizeDining::class.':settings.manage')->group(function (): void {
            Route::post('/', [SpecialDishController::class, 'store'])->name('store');
            Route::patch('/{specialDish}', [SpecialDishController::class, 'update'])->whereNumber('specialDish')->name('update');
            Route::delete('/{specialDish}', [SpecialDishController::class, 'destroy'])->whereNumber('specialDish')->name('destroy');
        });
    });

    Route::get('reports/period', [ReportController::class, 'period'])
        ->middleware(AuthorizeDining::class.':reports.view')->name('reports.period');
    Route::get('dashboard', [ReportController::class, 'dashboard'])->name('dashboard');
});
