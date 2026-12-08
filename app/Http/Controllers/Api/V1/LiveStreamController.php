<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Camera;
use App\Services\AuditLogger;
use App\Services\Live\LiveStreamToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class LiveStreamController extends Controller
{
    /**
     * Délivre l'URL d'un flux direct valable 30 secondes pour s'y raccorder.
     */
    public function store(Request $request, Camera $camera, LiveStreamToken $tokens, AuditLogger $audit): JsonResponse
    {
        Gate::authorize('viewLive', $camera);

        $audit->record('live.started', $camera, [], $camera->site);

        return response()->json([
            'data' => [
                'url' => '/live/ws?'.http_build_query([
                    'src' => $camera->frigate_name,
                    'token' => $tokens->issue($request->user(), $camera),
                ]),
                'expires_in' => LiveStreamToken::TTL_SECONDS,
                'max_duration' => (int) config('smarthome.live.max_duration_seconds'),
            ],
        ], 201);
    }
}
