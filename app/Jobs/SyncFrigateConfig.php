<?php

namespace App\Jobs;

use App\Services\Frigate\ConfigSync;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Régénère et applique la configuration Frigate après un changement de caméra.
 * Unique : plusieurs modifications rapprochées ne provoquent qu'un redémarrage.
 */
class SyncFrigateConfig implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $uniqueFor = 60;

    public function handle(ConfigSync $sync): void
    {
        $sync->apply();
    }
}
