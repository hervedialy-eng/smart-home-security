<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

// Pas de page publique : l'accueil mène au tableau de bord (connexion requise).
Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified', 'second-factor'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
});

require __DIR__.'/settings.php';
