<?php

namespace App\Http\Controllers;

use App\Enums\SiteMode;
use App\Models\Site;
use App\Models\SiteMembership;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        $sites = $user->sites()
            ->withCount(['cameras', 'devices'])
            ->orderBy('name')
            ->get()
            ->map(fn (Site $site) => $this->summary($site, $user->can('changeMode', $site)));

        return Inertia::render('dashboard', [
            'sites' => $sites,
            'modes' => array_map(fn (SiteMode $mode) => [
                'value' => $mode->value,
                'label' => $mode->label(),
            ], SiteMode::cases()),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(Site $site, bool $canChangeMode): array
    {
        /** @var SiteMembership $membership */
        $membership = $site->getRelation('pivot');

        return [
            'id' => $site->id,
            'name' => $site->name,
            'mode' => $site->mode->value,
            'mode_label' => $site->mode->label(),
            'mode_changed_at' => $site->mode_changed_at?->toIso8601String(),
            'role' => $membership->role->label(),
            'can_change_mode' => $canChangeMode,
            'cameras_count' => $site->cameras_count,
            'devices_count' => $site->devices_count,
        ];
    }
}
