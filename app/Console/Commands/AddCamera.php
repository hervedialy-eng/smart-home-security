<?php

namespace App\Console\Commands;

use App\Models\Site;
use App\Services\AuditLogger;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Déclare une caméra Frigate sur un site. Seul le NOM Frigate est enregistré :
 * l'URL RTSP et ses identifiants restent dans la configuration Frigate, hors base et hors Git.
 */
#[Signature('app:add-camera {site : Identifiant ou nom exact du site} {frigate_name : Nom de la caméra dans la configuration Frigate} {--name= : Nom affiché (par défaut : le nom Frigate)}')]
#[Description('Déclare une caméra Frigate sur un site (aucune URL ni identifiant stocké)')]
class AddCamera extends Command
{
    public function handle(AuditLogger $audit): int
    {
        $siteArg = (string) $this->argument('site');
        $site = ctype_digit($siteArg)
            ? Site::find((int) $siteArg)
            : Site::where('name', $siteArg)->first();

        if ($site === null) {
            $this->components->error("Site introuvable : {$siteArg}");

            return self::FAILURE;
        }

        $frigateName = (string) $this->argument('frigate_name');
        $name = (string) ($this->option('name') ?: $frigateName);

        // Un nom Frigate est un identifiant simple : refuser toute URL (rtsp://, identifiants…).
        $validator = Validator::make(
            ['frigate_name' => $frigateName, 'name' => $name],
            [
                'frigate_name' => [
                    'required', 'max:64', 'regex:/^[a-zA-Z0-9_-]+$/',
                    // Frigate est partagé par tous les sites : un nom en double (même sur un autre
                    // site) rendrait ses événements et états ambigus, donc ignorés par l'ingestion.
                    Rule::unique('cameras', 'frigate_name'),
                ],
                'name' => ['required', 'max:100'],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $camera = $site->cameras()->create(['name' => $name, 'frigate_name' => $frigateName]);
        $audit->record('camera.created', $camera, ['via' => 'console'], $site);

        $this->components->info("Caméra « {$name} » (Frigate : {$frigateName}) ajoutée au site {$site->name}.");

        return self::SUCCESS;
    }
}
