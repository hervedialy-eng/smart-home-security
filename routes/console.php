<?php

use App\Jobs\SyncDeviceStates;
use Illuminate\Support\Facades\Schedule;

// Exécuté par le service « scheduler » (php artisan schedule:work).

Schedule::command('app:health:check')->everyMinute()->withoutOverlapping();

Schedule::job(new SyncDeviceStates, config('smarthome.queues.normal'))->everyMinute();

// Durée de conservation : chaque nuit, heure d'Abidjan.
Schedule::command('app:media:expire')->dailyAt('03:30')->timezone('Africa/Abidjan')->withoutOverlapping();
