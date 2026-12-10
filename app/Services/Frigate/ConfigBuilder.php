<?php

namespace App\Services\Frigate;

use App\Enums\CameraSource;
use App\Models\Camera;
use Illuminate\Support\Collection;
use RuntimeException;
use Symfony\Component\Yaml\Yaml;

/**
 * Construit la configuration complète de Frigate : partie fixe (infra/frigate/base.yml)
 * + un flux go2rtc et une caméra Frigate par caméra déclarée dans la plateforme.
 *
 * Le résultat peut contenir des mots de passe de flux : il n'est jamais journalisé ni
 * versionné. Utiliser redact() avant tout affichage.
 */
class ConfigBuilder
{
    /** Taille de l'image analysée (16:9) : Frigate redimensionne le flux. */
    public const int DETECT_WIDTH = 640;

    public const int DETECT_HEIGHT = 360;

    public const int DETECT_FPS = 5;

    /**
     * @param  Collection<int, Camera>|null  $cameras
     */
    public function build(?Collection $cameras = null): string
    {
        $cameras ??= Camera::query()->orderBy('id')->get();

        $config = $this->base();
        $streams = [];
        $frigateCameras = [];
        // Noms déjà pris : un flux secondaire généré ne doit jamais écraser une autre caméra.
        $taken = $cameras->pluck('frigate_name')->flip()->all();

        foreach ($cameras as $camera) {
            $name = $camera->frigate_name;

            if ($camera->source_type === CameraSource::Test) {
                // Mire : flux principal pour l'enregistrement, flux réduit pour la détection.
                $streams[$name] = ['ffmpeg:virtual?video=testsrc&size=1280x720#video=h264'];
                $sub = "{$name}_sub";
                for ($i = 2; isset($taken[$sub]) || isset($streams[$sub]); $i++) {
                    $sub = "{$name}_sub{$i}";
                }
                $taken[$sub] = true;
                $streams[$sub] = ['ffmpeg:virtual?video=testsrc&size=640x360#video=h264'];
                $inputs = [
                    $this->restreamInput($name, ['record']),
                    $this->restreamInput($sub, ['detect']),
                ];
            } else {
                $streams[$name] = [$this->sourceFor($camera)];
                $inputs = [$this->restreamInput($name, ['record', 'detect'])];
            }

            $frigateCameras[$name] = [
                'enabled' => $camera->enabled,
                'ffmpeg' => ['inputs' => $inputs],
                'detect' => [
                    'width' => self::DETECT_WIDTH,
                    'height' => self::DETECT_HEIGHT,
                    'fps' => self::DETECT_FPS,
                ],
            ];
        }

        $config['go2rtc'] = ['streams' => $streams === [] ? new \stdClass : $streams];
        $config['cameras'] = $frigateCameras === [] ? new \stdClass : $frigateCameras;

        $header = '# FICHIER GÉNÉRÉ par la plateforme (page Caméras) le '.now()->toIso8601String()."\n"
            ."# Ne pas modifier à la main : partie fixe dans infra/frigate/base.yml.\n"
            ."# Peut contenir des adresses de flux avec mot de passe : ne jamais le versionner ni le partager.\n\n";

        return $header.Yaml::dump($config, 8, 4, Yaml::DUMP_OBJECT_AS_MAP | Yaml::DUMP_EMPTY_ARRAY_AS_SEQUENCE);
    }

    /**
     * Adresse lue par go2rtc pour une caméra non fictive.
     */
    public function sourceFor(Camera $camera): string
    {
        return match ($camera->source_type) {
            // Le script du Mac publie la webcam sur le port 8554 local du Mac (MediaMTX).
            CameraSource::MacWebcam => 'rtsp://host.docker.internal:8554/'.config('smarthome.frigate.mac_webcam_path'),
            CameraSource::Rtsp => (string) $camera->source_url,
            CameraSource::Test => 'ffmpeg:virtual?video=testsrc&size=1280x720#video=h264',
        };
    }

    /**
     * Masque les mots de passe des adresses de flux (pour affichage ou message d'erreur).
     */
    public static function redact(string $text): string
    {
        // Gourmand jusqu'au dernier « @ » avant le chemin : tout le mot de passe est masqué.
        return (string) preg_replace('#([a-z][a-z0-9+.-]*://[^:@/\s\'"]*):[^/\s\'"]*@#i', '$1:••••@', $text);
    }

    /**
     * @param  list<string>  $roles
     * @return array<string, mixed>
     */
    private function restreamInput(string $stream, array $roles): array
    {
        // Frigate lit le flux via son go2rtc interne (une seule connexion à la caméra).
        return [
            'path' => "rtsp://127.0.0.1:8554/{$stream}",
            'input_args' => 'preset-rtsp-restream',
            'roles' => $roles,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function base(): array
    {
        $path = (string) config('smarthome.frigate.base_config_path');

        if (! is_readable($path)) {
            throw new RuntimeException("Configuration de base Frigate introuvable : {$path}");
        }

        $base = Yaml::parseFile($path);

        if (! is_array($base)) {
            throw new RuntimeException('Configuration de base Frigate invalide.');
        }

        unset($base['go2rtc'], $base['cameras']);

        return $base;
    }
}
