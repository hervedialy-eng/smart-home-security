<?php

namespace App\Services\Frigate;

use App\Jobs\PropagateSiteMode;
use App\Models\Site;
use App\Services\AuditLogger;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Applique la configuration générée à Frigate.
 *
 *  1. POST /api/config/save?save_option=restart : Frigate VALIDE la configuration,
 *     l'écrit dans /config/config.yml puis redémarre (go2rtc compris).
 *  2. Frigate injoignable : la configuration est écrite directement dans le fichier
 *     partagé (si configuré) et sera prise en compte au prochain démarrage de Frigate.
 *
 * Le dernier résultat est conservé pour l'affichage (page Caméras).
 */
class ConfigSync
{
    public const string STATUS_KEY = 'frigate:config-sync';

    public function __construct(
        private readonly ConfigBuilder $builder,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return array{status: string, message: string, at: string}
     */
    public function apply(): array
    {
        try {
            $yaml = $this->builder->build();
        } catch (Throwable $e) {
            return $this->remember('error', 'Configuration impossible à générer : '.ConfigBuilder::redact($e->getMessage()));
        }

        try {
            $response = Http::baseUrl(rtrim((string) config('smarthome.frigate.url'), '/').'/api/')
                ->timeout(config('smarthome.frigate.timeout'))
                ->withOptions(['allow_redirects' => false])
                ->withBody($yaml, 'text/plain')
                ->post('config/save?save_option=restart');
        } catch (ConnectionException) {
            return $this->writeFileFallback($yaml);
        }

        if ($response->successful()) {
            $this->reapplyModesAfterRestart();
            $this->audit->record('frigate.config_applied', null, ['via' => 'api']);

            return $this->remember('applied', 'Configuration acceptée par Frigate. Redémarrage en cours (environ 30 secondes).');
        }

        $detail = (string) ($response->json('message') ?? $response->body());
        $detail = Str::limit(trim(ConfigBuilder::redact(strip_tags(html_entity_decode($detail)))), 600);
        $this->audit->record('frigate.config_rejected', null, ['http_status' => $response->status()]);

        return $this->remember('error', "Frigate a refusé la configuration (HTTP {$response->status()}). {$detail}");
    }

    /**
     * @return array{status: string, message: string, at: string}|null
     */
    public function lastResult(): ?array
    {
        $value = Cache::get(self::STATUS_KEY);

        if (! is_array($value) || ! isset($value['status'], $value['message'], $value['at'])) {
            return null;
        }

        return [
            'status' => (string) $value['status'],
            'message' => (string) $value['message'],
            'at' => (string) $value['at'],
        ];
    }

    public function markPending(): void
    {
        $this->remember('pending', 'Mise à jour de Frigate en cours…');
    }

    /**
     * @return array{status: string, message: string, at: string}
     */
    private function writeFileFallback(string $yaml): array
    {
        $path = (string) config('smarthome.frigate.config_path');

        if ($path !== '' && is_dir(dirname($path)) && (! file_exists($path) || is_writable($path))) {
            file_put_contents($path, $yaml, LOCK_EX);
            @chmod($path, 0640);
            $this->audit->record('frigate.config_applied', null, ['via' => 'file']);

            return $this->remember('pending', 'Frigate est injoignable (arrêté ?). Configuration enregistrée : elle sera appliquée au prochain démarrage de Frigate.');
        }

        return $this->remember('error', 'Frigate est injoignable et le fichier de configuration ne peut pas être écrit. Démarrez Frigate puis cliquez sur « Resynchroniser ».');
    }

    /**
     * Le redémarrage remet détection et enregistrement aux valeurs du fichier :
     * on renvoie le mode de chaque site une fois Frigate relancé.
     */
    private function reapplyModesAfterRestart(): void
    {
        foreach (Site::query()->whereHas('cameras')->get() as $site) {
            PropagateSiteMode::dispatch($site->id, $site->mode)
                ->onQueue(config('smarthome.queues.critical'))
                ->delay(now()->addSeconds((int) config('smarthome.frigate.restart_grace_seconds')));
        }
    }

    /**
     * @return array{status: string, message: string, at: string}
     */
    private function remember(string $status, string $message): array
    {
        $result = ['status' => $status, 'message' => $message, 'at' => now()->toIso8601String()];
        Cache::forever(self::STATUS_KEY, $result);

        return $result;
    }
}
