<?php

namespace App\Console\Commands;

use App\Enums\SiteRole;
use App\Models\Site;
use App\Models\User;
use App\Notifications\SystemHealthAlert;
use App\Services\AuditLogger;
use App\Services\Health\ComponentHealth;
use App\Services\Health\HealthStatus;
use App\Services\Health\SystemHealth;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Vérifie chaque minute l'état de la plateforme. Une brique doit être en défaut sur
 * plusieurs vérifications consécutives avant d'alerter ; son rétablissement est
 * signalé une fois. Chaque changement d'état est journalisé. Les informations propres
 * à un site (caméras) ne sont envoyées qu'aux administrateurs de ce site.
 */
#[Signature('app:health:check')]
#[Description('Vérifie la santé de la plateforme et alerte les administrateurs en cas de panne')]
class CheckSystemHealth extends Command
{
    public const string SNAPSHOT_KEY = 'health.snapshot';

    private AuditLogger $audit;

    public function handle(SystemHealth $health, AuditLogger $audit): int
    {
        $this->audit = $audit;
        $needed = max(1, (int) config('smarthome.health.failures_before_alert'));
        $platform = $health->platform();

        // Briques communes : tous les administrateurs de site sont concernés.
        foreach ($platform as $component) {
            $this->track($component, $component->key, $needed, fn () => $this->admins());
        }

        // Application des modes : calculée site par site, alertes aux seuls administrateurs du site.
        $problems = array_filter($platform, fn (ComponentHealth $c) => $c->status->isProblem());

        foreach (Site::query()->pluck('id') as $siteId) {
            $component = $health->cameraSync([(int) $siteId]);
            $this->track($component, "camera_sync.{$siteId}", $needed, fn () => $this->admins((int) $siteId), (int) $siteId);

            if ($component->status->isProblem()) {
                $problems[] = $component;
            }
        }

        Cache::forever(self::SNAPSHOT_KEY, ['checked_at' => now()->toIso8601String()]);

        $this->info(count($problems) === 0 ? 'Tout est opérationnel.' : count($problems).' brique(s) en défaut.');

        return self::SUCCESS;
    }

    /**
     * Compte les échecs consécutifs d'une brique, alerte une fois au seuil, puis une fois au
     * rétablissement. L'état « alerté » n'est enregistré qu'après un envoi réussi : un échec
     * d'envoi sera retenté à la vérification suivante.
     *
     * @param  callable(): Collection<int, User>  $recipients
     */
    private function track(ComponentHealth $component, string $trackingKey, int $needed, callable $recipients, ?int $siteId = null): void
    {
        $failuresKey = "health.failures.{$trackingKey}";
        $alertedKey = "health.alerted.{$trackingKey}";
        $alerted = Cache::get($alertedKey);

        if ($component->status->isProblem()) {
            $failures = (int) Cache::get($failuresKey, 0) + 1;
            Cache::forever($failuresKey, $failures);

            if ($failures >= $needed && $alerted !== $component->status->value
                && $this->notifyAdmins($component, $recipients(), $siteId)) {
                Cache::forever($alertedKey, $component->status->value);
            }

            return;
        }

        Cache::forget($failuresKey);

        if ($component->status === HealthStatus::Ok && $alerted !== null
            && $this->notifyAdmins($component, $recipients(), $siteId)) {
            Cache::forget($alertedKey);
        }
    }

    /**
     * @return Collection<int, User>
     */
    private function admins(?int $siteId = null): Collection
    {
        return User::query()
            ->whereHas('sites', function ($q) use ($siteId) {
                $q->where('site_user.role', SiteRole::Admin->value);

                if ($siteId !== null) {
                    $q->where('sites.id', $siteId);
                }
            })
            ->get();
    }

    /**
     * @param  Collection<int, User>  $admins
     */
    private function notifyAdmins(ComponentHealth $component, Collection $admins, ?int $siteId): bool
    {
        try {
            Notification::send($admins, new SystemHealthAlert($component));
        } catch (Throwable $e) {
            report($e);
            $this->warn("Alerte « {$component->key} » non envoyée, nouvel essai à la prochaine vérification.");

            return false;
        }

        $this->audit->record('health.changed', metadata: array_filter([
            'component' => $component->key,
            'status' => $component->status->value,
            'site_id' => $siteId,
            'notified' => $admins->count(),
        ], fn ($v) => $v !== null));

        return true;
    }
}
