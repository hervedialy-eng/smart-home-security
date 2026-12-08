<?php

namespace App\Services\Health;

use App\Models\Camera;
use App\Services\Frigate\MessageHandler;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Throwable;

/**
 * État de chaque brique de la plateforme. Les messages restent génériques :
 * aucune trace d'exception, de chemin interne ni de secret n'est exposée.
 */
class SystemHealth
{
    public function __construct(private readonly HealthRegistry $registry) {}

    /**
     * État complet vu par un administrateur : briques communes à la plateforme, puis
     * application des modes limitée aux caméras des sites indiqués.
     *
     * @param  list<int>  $siteIds
     * @return list<ComponentHealth>
     */
    public function check(array $siteIds): array
    {
        $components = $this->platform();
        array_splice($components, 5, 0, [$this->cameraSync($siteIds)]);

        return $components;
    }

    /**
     * Briques partagées par tous les sites (aucune donnée propre à un site).
     *
     * @return list<ComponentHealth>
     */
    public function platform(): array
    {
        return [
            $this->guard('database', 'Base de données', fn () => $this->database()),
            $this->guard('cache', 'Cache et sessions', fn () => $this->cache()),
            $this->guard('queue', 'Files de traitement', fn () => $this->queue()),
            $this->guard('mqtt_listener', 'Réception des événements (MQTT)', fn () => $this->listener()),
            $this->guard('frigate', 'Frigate (vidéo)', fn () => $this->frigate()),
            $this->guard('home_assistant', 'Home Assistant (domotique)', fn () => $this->homeAssistant()),
            $this->guard('disk', 'Espace disque', fn () => $this->disk()),
            $this->guard('backup', 'Sauvegarde', fn () => $this->backup()),
        ];
    }

    /**
     * Application des modes, limitée aux caméras des sites indiqués (isolement des sites).
     *
     * @param  list<int>  $siteIds
     */
    public function cameraSync(array $siteIds): ComponentHealth
    {
        return $this->guard('camera_sync', 'Modes appliqués aux caméras', fn () => $this->cameraSyncFor($siteIds));
    }

    /**
     * Une sonde qui dépend d'un service en panne (cache, base) ne doit pas interrompre
     * la vérification des autres briques : elle passe en « inconnu ».
     *
     * @param  callable(): ComponentHealth  $probe
     */
    private function guard(string $key, string $name, callable $probe): ComponentHealth
    {
        try {
            return $probe();
        } catch (Throwable) {
            return new ComponentHealth($key, $name, HealthStatus::Unknown, 'Vérification impossible');
        }
    }

    private function database(): ComponentHealth
    {
        try {
            DB::select('select 1');

            return new ComponentHealth('database', 'Base de données', HealthStatus::Ok);
        } catch (Throwable) {
            return new ComponentHealth('database', 'Base de données', HealthStatus::Down, 'Connexion impossible');
        }
    }

    private function cache(): ComponentHealth
    {
        try {
            $probe = bin2hex(random_bytes(4));
            Cache::put('health.probe', $probe, 60);

            return Cache::get('health.probe') === $probe
                ? new ComponentHealth('cache', 'Cache et sessions', HealthStatus::Ok)
                : new ComponentHealth('cache', 'Cache et sessions', HealthStatus::Down, 'Lecture incohérente');
        } catch (Throwable) {
            return new ComponentHealth('cache', 'Cache et sessions', HealthStatus::Down, 'Connexion impossible');
        }
    }

    private function queue(): ComponentHealth
    {
        try {
            $critical = Queue::size(config('smarthome.queues.critical'));
        } catch (Throwable) {
            return new ComponentHealth('queue', 'Files de traitement', HealthStatus::Down, 'File inaccessible');
        }

        $threshold = (int) config('smarthome.health.critical_queue_threshold');

        return $critical > $threshold
            ? new ComponentHealth('queue', 'Files de traitement', HealthStatus::Degraded, "{$critical} tâches critiques en attente")
            : new ComponentHealth('queue', 'Files de traitement', HealthStatus::Ok, "{$critical} en attente");
    }

    private function listener(): ComponentHealth
    {
        $signal = $this->registry->signal('mqtt_listener');
        $name = 'Réception des événements (MQTT)';

        if ($signal === null) {
            return new ComponentHealth('mqtt_listener', $name, HealthStatus::Unknown, 'Jamais démarrée');
        }

        return $signal['at']->lt(now()->subSeconds(120))
            ? new ComponentHealth('mqtt_listener', $name, HealthStatus::Down, 'Aucun signe de vie depuis '.$this->since($signal['at']))
            : new ComponentHealth('mqtt_listener', $name, HealthStatus::Ok);
    }

    private function frigate(): ComponentHealth
    {
        $availability = Cache::get(MessageHandler::AVAILABILITY_CACHE_KEY);
        $state = is_array($availability) ? ($availability['state'] ?? null) : null;

        return match ($state) {
            'online' => new ComponentHealth('frigate', 'Frigate (vidéo)', HealthStatus::Ok),
            'offline', 'stopped' => new ComponentHealth('frigate', 'Frigate (vidéo)', HealthStatus::Down, 'Frigate signale : '.$state),
            default => new ComponentHealth('frigate', 'Frigate (vidéo)', HealthStatus::Unknown, 'État non reçu'),
        };
    }

    /**
     * @param  list<int>  $siteIds
     */
    private function cameraSyncFor(array $siteIds): ComponentHealth
    {
        $cameras = Camera::query()->whereIn('site_id', $siteIds)->whereNotNull('frigate_desired')->get();
        $mismatch = $cameras->filter(fn (Camera $c) => $c->frigateSyncState() === 'mismatch')->count();
        $stale = $cameras->filter(fn (Camera $c) => $c->frigateSyncState() === 'pending'
            && $c->frigate_requested_at?->lt(now()->subMinutes(2)))->count();
        $name = 'Modes appliqués aux caméras';

        if ($mismatch > 0) {
            return new ComponentHealth('camera_sync', $name, HealthStatus::Down, "{$mismatch} caméra(s) en écart avec le mode demandé");
        }

        return $stale > 0
            ? new ComponentHealth('camera_sync', $name, HealthStatus::Degraded, "{$stale} caméra(s) sans confirmation")
            : new ComponentHealth('camera_sync', $name, HealthStatus::Ok);
    }

    private function homeAssistant(): ComponentHealth
    {
        $signal = $this->registry->signal('home_assistant');
        $name = 'Home Assistant (domotique)';

        if ($signal === null) {
            return new ComponentHealth('home_assistant', $name, HealthStatus::Unknown, 'Pas encore interrogé');
        }

        if ($signal['at']->lt(now()->subMinutes(5))) {
            return new ComponentHealth('home_assistant', $name, HealthStatus::Unknown, 'Dernière vérification '.$this->since($signal['at']));
        }

        return $signal['ok']
            ? new ComponentHealth('home_assistant', $name, HealthStatus::Ok)
            : new ComponentHealth('home_assistant', $name, HealthStatus::Down, $signal['detail']);
    }

    private function disk(): ComponentHealth
    {
        $free = @disk_free_space(storage_path());
        $total = @disk_total_space(storage_path());

        if ($free === false || $total === false || $total <= 0) {
            return new ComponentHealth('disk', 'Espace disque', HealthStatus::Unknown);
        }

        $percent = (int) round($free / $total * 100);
        $status = match (true) {
            $percent < (int) config('smarthome.health.disk_critical_percent') => HealthStatus::Down,
            $percent < (int) config('smarthome.health.disk_warning_percent') => HealthStatus::Degraded,
            default => HealthStatus::Ok,
        };

        return new ComponentHealth('disk', 'Espace disque', $status, "{$percent} % libre");
    }

    private function backup(): ComponentHealth
    {
        $name = 'Sauvegarde';
        $file = (string) config('smarthome.backup.status_file');
        $raw = is_readable($file) ? file_get_contents($file, length: 4096) : false;
        $status = $raw !== false ? json_decode($raw, true) : null;

        if (! is_array($status) || ! is_string($status['finished_at'] ?? null)) {
            return new ComponentHealth('backup', $name, HealthStatus::Unknown, 'Aucune sauvegarde enregistrée');
        }

        try {
            $finished = Carbon::parse($status['finished_at']);
        } catch (Throwable) {
            return new ComponentHealth('backup', $name, HealthStatus::Unknown, 'Statut illisible');
        }

        if (($status['ok'] ?? false) !== true) {
            return new ComponentHealth('backup', $name, HealthStatus::Down, 'Dernière sauvegarde en échec ('.$this->since($finished).')');
        }

        return $finished->lt(now()->subHours((int) config('smarthome.backup.max_age_hours')))
            ? new ComponentHealth('backup', $name, HealthStatus::Degraded, 'Dernière sauvegarde réussie '.$this->since($finished))
            : new ComponentHealth('backup', $name, HealthStatus::Ok, 'Réussie '.$this->since($finished));
    }

    private function since(Carbon $time): string
    {
        // locale() avec argument fixe la langue de l'instance (son retour est typé static|string).
        $time->locale('fr');

        return $time->diffForHumans();
    }
}
