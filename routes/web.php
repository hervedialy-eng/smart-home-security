<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EventPageController;
use Illuminate\Support\Facades\Route;

// Pas de page publique : l'accueil mène au tableau de bord (connexion requise).
Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified', 'second-factor'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::get('events', [EventPageController::class, 'index'])->name('events.index');
    Route::get('events/{event}', [EventPageController::class, 'show'])->name('events.show');
    Route::patch('events/{event}/review', [EventPageController::class, 'review'])->name('events.review');
});

require __DIR__.'/settings.php';
