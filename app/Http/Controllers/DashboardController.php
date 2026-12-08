<?php

namespace App\Http\Controllers;

use App\Enums\SiteMode;
use App\Models\Site;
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
            ->map(fn (Site $site) => [
                'id' => $site->id,
                'name' => $site->name,
                'mode' => $site->mode->value,
                'mode_label' => $site->mode->label(),
                'mode_changed_at' => $site->mode_changed_at?->toIso8601String(),
                'role' => $site->pivot->role->label(),
                'can_change_mode' => $user->can('changeMode', $site),
                'cameras_count' => $site->cameras_count,
                'devices_count' => $site->devices_count,
            ]);

        return Inertia::render('dashboard', [
            'sites' => $sites,
            'modes' => array_map(fn (SiteMode $mode) => [
                'value' => $mode->value,
                'label' => $mode->label(),
            ], SiteMode::cases()),
        ]);
    }
}
