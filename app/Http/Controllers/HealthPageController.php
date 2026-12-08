<?php

namespace App\Http\Controllers;

use App\Console\Commands\CheckSystemHealth;
use App\Enums\SiteRole;
use App\Services\Health\ComponentHealth;
use App\Services\Health\SystemHealth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Page Santé : réservée aux administrateurs d'au moins un site. Les caméras prises en
 * compte sont limitées aux sites qu'il administre.
 */
class HealthPageController extends Controller
{
    public function __invoke(Request $request, SystemHealth $health): Response
    {
        /** @var list<int> $siteIds */
        $siteIds = $request->user()->sites()
            ->wherePivot('role', SiteRole::Admin->value)
            ->pluck('sites.id')->map(fn ($id) => (int) $id)->values()->all();

        abort_if($siteIds === [], 403);

        $request->user()->unreadNotifications()
            ->where('data->kind', 'health')
            ->update(['read_at' => now()]);

        $snapshot = Cache::get(CheckSystemHealth::SNAPSHOT_KEY);

        return Inertia::render('health/index', [
            // État calculé à l'instant, et date de la dernière vérification planifiée.
            'components' => array_map(fn (ComponentHealth $c) => $c->toArray(), $health->check($siteIds)),
            'last_scheduled_check' => is_array($snapshot) ? ($snapshot['checked_at'] ?? null) : null,
        ]);
    }
}
