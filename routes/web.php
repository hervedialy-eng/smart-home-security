<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EventPageController;
use App\Http\Controllers\HealthPageController;
use App\Http\Controllers\LiveAuthorizeController;
use App\Http\Controllers\LivePageController;
use Illuminate\Support\Facades\Route;

// Pas de page publique : l'accueil mène au tableau de bord (connexion requise).
Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified', 'second-factor'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::get('events', [EventPageController::class, 'index'])->name('events.index');
    Route::get('events/{event}', [EventPageController::class, 'show'])->name('events.show');
    Route::get('live', LivePageController::class)->name('live.index');
    Route::get('health', HealthPageController::class)->name('health.index');
    Route::patch('events/{event}/review', [EventPageController::class, 'review'])->name('events.review');
});

// Sous-requête nginx (auth_request) : jamais exposée directement, voir infra/nginx/default.conf.
Route::get('internal/live/authorize', LiveAuthorizeController::class)->name('live.authorize');

require __DIR__.'/settings.php';
