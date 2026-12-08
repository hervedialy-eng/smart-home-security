<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\MediaStatus;
use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Services\AuditLogger;
use App\Services\Frigate\MediaClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Relais authentifié des captures et clips Frigate. Le navigateur ne parle
 * jamais directement à Frigate, et chaque consultation est journalisée.
 */
class MediaController extends Controller
{
    private const int AUDIT_WINDOW_MINUTES = 10;

    private const array PASSTHROUGH_HEADERS = ['Content-Length', 'Content-Range', 'Accept-Ranges'];

    public function show(Request $request, Media $media, MediaClient $client, AuditLogger $audit): StreamedResponse|JsonResponse
    {
        $event = $media->event;
        Gate::authorize('view', $event);

        if ($media->status === MediaStatus::Expired) {
            return response()->json(['message' => 'media_expired'], 410);
        }

        $range = $request->header('Range');

        try {
            $upstream = $client->fetch($media, $range);
        } catch (ConnectionException) {
            Log::warning('Frigate injoignable pour un média.', ['media_id' => $media->id]);

            return response()->json(['message' => 'media_unavailable'], 502);
        }

        if (! in_array($upstream->status(), [200, 206], true)) {
            return response()->json(['message' => 'media_unavailable'], $upstream->status() === 404 ? 404 : 502);
        }

        // Toute consultation est tracée, quel que soit l'en-tête Range fourni par le client.
        // Un clip lu par morceaux génère plusieurs requêtes : une seule entrée par
        // utilisateur et par média sur la fenêtre, dédupliquée côté serveur.
        $dedupKey = "audit:media.viewed:{$request->user()->id}:{$media->id}";
        if (Cache::add($dedupKey, true, now()->addMinutes(self::AUDIT_WINDOW_MINUTES))) {
            $audit->record('media.viewed', $media, ['kind' => $media->kind->value], $event->site);
        }

        $headers = [
            'Content-Type' => $media->kind->contentType(),
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];

        foreach (self::PASSTHROUGH_HEADERS as $name) {
            if ($upstream->header($name) !== '') {
                $headers[$name] = $upstream->header($name);
            }
        }

        $body = $upstream->toPsrResponse()->getBody();

        return new StreamedResponse(function () use ($body) {
            while (! $body->eof()) {
                echo $body->read(65536);
                flush();
            }
        }, $upstream->status(), $headers);
    }
}
