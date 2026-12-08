<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CameraResource;
use App\Http\Resources\DeviceResource;
use App\Http\Resources\SiteResource;
use App\Models\Site;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class SiteController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $sites = $request->user()->sites()
            ->withCount(['cameras', 'devices'])
            ->orderBy('name')
            ->paginate(20);

        return SiteResource::collection($sites);
    }

    public function show(Site $site): SiteResource
    {
        Gate::authorize('view', $site);

        return new SiteResource($site->loadCount(['cameras', 'devices']));
    }

    public function cameras(Site $site): AnonymousResourceCollection
    {
        Gate::authorize('view', $site);

        return CameraResource::collection($site->cameras()->orderBy('name')->paginate(50));
    }

    public function devices(Site $site): AnonymousResourceCollection
    {
        Gate::authorize('view', $site);

        return DeviceResource::collection($site->devices()->orderBy('name')->paginate(50));
    }
}
