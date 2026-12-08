<?php

use App\Http\Controllers\Api\V1\CommandController;
use App\Http\Controllers\Api\V1\EventController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\SiteController;
use App\Http\Controllers\Api\V1\SiteModeController;
use Illuminate\Support\Facades\Route;

// Préfixe /api/v1 et groupe « web » appliqués dans bootstrap/app.php.

Route::get('health', HealthController::class)->name('health');

Route::middleware(['auth', 'verified', 'second-factor', 'throttle:api'])->group(function () {
    Route::get('sites', [SiteController::class, 'index'])->name('sites.index');
    Route::get('sites/{site}', [SiteController::class, 'show'])->name('sites.show');
    Route::get('sites/{site}/cameras', [SiteController::class, 'cameras'])->name('sites.cameras');
    Route::get('sites/{site}/devices', [SiteController::class, 'devices'])->name('sites.devices');
    Route::put('sites/{site}/mode', SiteModeController::class)->name('sites.mode');

    Route::get('events', [EventController::class, 'index'])->name('events.index');
    Route::get('events/{event}', [EventController::class, 'show'])->name('events.show');

    Route::post('devices/{device}/commands', [CommandController::class, 'store'])
        ->middleware('throttle:commands')
        ->name('commands.store');
    Route::get('commands/{command}', [CommandController::class, 'show'])->name('commands.show');
});
