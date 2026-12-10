<?php

namespace App\Http\Controllers;

use App\Models\Camera;
use App\Services\EventSearch;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LivePageController extends Controller
{
    public function __invoke(Request $request, EventSearch $search): Response
    {
        $user = $request->user();

        $cameras = Camera::query()
            ->with('site:id,name,mode')
            ->whereIn('site_id', $search->visibleSiteIds($user))
            ->where('enabled', true)
            ->orderBy('site_id')
            ->orderBy('name')
            ->get()
            ->map(fn (Camera $camera) => [
                'id' => $camera->id,
                'name' => $camera->name,
                'site' => $camera->site->name,
                'live_allowed' => $user->can('viewLive', $camera),
                'blocked_reason' => $camera->site->mode->allowsLiveView() ? null : 'Site en mode confidentialité',
                'frigate_sync' => $camera->frigateSyncState(),
            ]);

        return Inertia::render('live/index', ['cameras' => $cameras]);
    }
}
