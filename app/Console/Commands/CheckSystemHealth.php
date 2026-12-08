<?php

namespace App\Console\Commands;

use App\Enums\SiteRole;
use App\Models\User;
use App\Notifications\SystemHealthAlert;
use App\Services\AuditLogger;
use App\Services\Health\ComponentHealth;
use App\Services\Health\HealthStatus;
use App\Services\Health\SystemHealth;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

/**
 * Vérifie chaque minute l'état de la plateforme. Une brique doit être en défaut sur
 * plusieurs vérifications consécutives avant d'alerter ; son rétablissement est
 * signalé une fois. Chaque changement d'état est journalisé.
 */
#[Signature('app:health:check')]
#[Description('Vérifie la santé de la plateforme et alerte les administrateurs en cas de panne')]
class CheckSystemHealth extends Command
{
    public const string SNAPSHOT_KEY = 'health.snapshot';

    public function handle(SystemHealth $health, AuditLogger $audit): int
    {
        $components = $health->check();
        $needed = max(1, (int) config('smarthome.health.failures_before_alert'));

        foreach ($components as $component) {
            $failuresKey = "health.failures.{$component->key}";
            $alertedKey = "health.alerted.{$component->key}";

            if ($component->status->isProblem()) {
                $failures = (int) Cache::get($failuresKey, 0) + 1;
                Cache::forever($failuresKey, $failures);
                $alerted = Cache::get($alertedKey);

                if ($failures >= $needed && $alerted !== $component->status->value) {
                    Cache::forever($alertedKey, $component->status->value);
                    $this->notifyAdmins($component, $audit);
                }

                continue;
            }

            Cache::forget($failuresKey);

            // Rétablissement après une alerte envoyée : on prévient une seule fois.
            if ($component->status === HealthStatus::Ok && Cache::pull($alertedKey) !== null) {
                $this->notifyAdmins($component, $audit);
            }
        }

        Cache::forever(self::SNAPSHOT_KEY, [
            'checked_at' => now()->toIso8601String(),
            'components' => array_map(fn (ComponentHealth $c) => $c->toArray(), $components),
        ]);

        $problems = array_filter($components, fn (ComponentHealth $c) => $c->status->isProblem());
        $this->info(count($problems) === 0 ? 'Tout est opérationnel.' : count($problems).' brique(s) en défaut.');

        return self::SUCCESS;
    }

    private function notifyAdmins(ComponentHealth $component, AuditLogger $audit): void
    {
        $admins = User::query()
            ->whereHas('sites', fn ($q) => $q->where('site_user.role', SiteRole::Admin->value))
            ->get();

        Notification::send($admins, new SystemHealthAlert($component));

        $audit->record('health.changed', metadata: [
            'component' => $component->key,
            'status' => $component->status->value,
            'notified' => $admins->count(),
        ]);
    }
}
