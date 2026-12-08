<?php

namespace App\Services\Frigate;

use App\Models\Media;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

/**
 * Lit un média sur l'API interne de Frigate. Seuls des chemins de la forme
 * « events/<id>/snapshot.jpg » ou « events/<id>/clip.mp4 » sont acceptés :
 * aucune URL fournie par un client ne peut atteindre un autre service.
 */
class MediaClient
{
    public const string URI_PATTERN = '#^events/[A-Za-z0-9._-]{1,64}/(snapshot\.jpg|clip\.mp4)$#';

    /**
     * @throws ConnectionException
     */
    public function fetch(Media $media, ?string $range = null): Response
    {
        if (! preg_match(self::URI_PATTERN, $media->uri)) {
            throw new InvalidArgumentException('Référence de média invalide.');
        }

        $request = Http::baseUrl(rtrim((string) config('smarthome.frigate.url'), '/').'/api/')
            ->timeout(config('smarthome.frigate.timeout'))
            ->withOptions(['stream' => true, 'allow_redirects' => false]);

        if ($range !== null && preg_match('/^bytes=\d*-\d*$/', $range)) {
            $request = $request->withHeaders(['Range' => $range]);
        }

        return $request->get($media->uri);
    }

    /**
     * Marque une détection comme conservée dans Frigate. Vrai si Frigate l'a confirmé.
     */
    public function retain(string $detectionId): bool
    {
        if (! preg_match('/^[A-Za-z0-9._-]{1,64}$/', $detectionId)) {
            return false;
        }

        try {
            return Http::baseUrl(rtrim((string) config('smarthome.frigate.url'), '/').'/api/')
                ->timeout(config('smarthome.frigate.timeout'))
                ->withOptions(['allow_redirects' => false])
                ->post("events/{$detectionId}/retain")
                ->successful();
        } catch (ConnectionException) {
            return false;
        }
    }
}
