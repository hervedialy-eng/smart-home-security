<?php

namespace App\Console\Commands;

use App\Services\Frigate\ConfigBuilder;
use App\Services\Frigate\ConfigSync;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Régénère la configuration Frigate à partir des caméras de la plateforme et l'applique.
 * --show affiche la configuration (mots de passe masqués) sans rien envoyer.
 */
#[Signature('app:frigate-sync {--show : Afficher la configuration générée (mots de passe masqués) sans l\'appliquer}')]
#[Description('Génère la configuration Frigate/go2rtc depuis les caméras et l\'applique')]
class SyncFrigateConfigCommand extends Command
{
    public function handle(ConfigBuilder $builder, ConfigSync $sync): int
    {
        if ($this->option('show')) {
            $this->line(ConfigBuilder::redact($builder->build()));

            return self::SUCCESS;
        }

        $result = $sync->apply();

        if ($result['status'] === 'error') {
            $this->components->error($result['message']);

            return self::FAILURE;
        }

        $this->components->info($result['message']);

        return self::SUCCESS;
    }
}
