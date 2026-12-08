<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\SiteMode;
use App\Http\Controllers\Controller;
use App\Http\Resources\SiteResource;
use App\Models\Site;
use App\Services\SiteModeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SiteModeController extends Controller
{
    public function __invoke(Request $request, Site $site, SiteModeService $modes): SiteResource|RedirectResponse
    {
        Gate::authorize('changeMode', $site);

        $validated = $request->validate([
            'mode' => ['required', Rule::enum(SiteMode::class)],
        ]);

        $modes->change($site, SiteMode::from($validated['mode']), $request->user());

        if ($request->header('X-Inertia')) {
            return back();
        }

        return new SiteResource($site->loadCount(['cameras', 'devices']));
    }
}
