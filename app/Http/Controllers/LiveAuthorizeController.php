<?php

namespace App\Http\Controllers;

use App\Models\Camera;
use App\Services\Live\LiveStreamToken;
use App\Services\SecondFactorSession;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Cible de l'auth_request nginx avant tout raccordement à go2rtc.
 * Accessible uniquement en sous-requête interne (location « internal » dans nginx).
 * Répond 204 (autorisé), 401 ou 403 ; jamais de redirection.
 */
class LiveAuthorizeController extends Controller
{
    public function __invoke(Request $request, LiveStreamToken $tokens, SecondFactorSession $secondFactor): Response
    {
        // Paramètre FastCGI posé par nginx, jamais un en-tête fourni par le client.
        $original = $request->server('LIVE_ORIGINAL_URI');

        if (! is_string($original)) {
            return response()->noContent(403);
        }

        $path = parse_url($original, PHP_URL_PATH);
        parse_str((string) parse_url($original, PHP_URL_QUERY), $query);

        // Forme exacte : /live/ws?src=<caméra>&token=<jeton>, rien d'autre ne passe vers go2rtc.
        if ($path !== '/live/ws' || array_keys($query) !== ['src', 'token']
            || ! is_string($query['src']) || ! is_string($query['token'])
            || ! preg_match('/^[A-Za-z0-9_-]{1,64}$/', $query['src'])) {
            return response()->noContent(403);
        }

        $user = $request->user();

        if ($user === null || (config('smarthome.require_second_factor') && ! $secondFactor->isVerified())) {
            return response()->noContent(401);
        }

        $claims = $tokens->verify($query['token']);

        if ($claims === null || $claims['user_id'] !== $user->id) {
            return response()->noContent(403);
        }

        $camera = Camera::query()->with('site')->find($claims['camera_id']);

        // Le mode a pu passer en confidentialité depuis la délivrance du jeton.
        if ($camera === null || $camera->frigate_name !== $query['src'] || Gate::forUser($user)->denies('viewLive', $camera)) {
            return response()->noContent(403);
        }

        return response()->noContent();
    }
}
