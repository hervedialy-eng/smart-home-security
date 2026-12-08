<?php

namespace App\Services\Live;

use App\Models\Camera;
use App\Models\User;

/**
 * Jeton court (HMAC) qui autorise l'ouverture d'un flux direct pour un
 * utilisateur et une caméra. Vérifié par nginx (auth_request) au moment du
 * raccordement WebSocket ; la session de l'utilisateur est vérifiée en plus.
 */
class LiveStreamToken
{
    public const int TTL_SECONDS = 30;

    public function issue(User $user, Camera $camera): string
    {
        $payload = $this->encode((string) json_encode([
            'u' => $user->id,
            'c' => $camera->id,
            'exp' => now()->getTimestamp() + self::TTL_SECONDS,
        ]));

        return $payload.'.'.$this->sign($payload);
    }

    /**
     * @return array{user_id: int, camera_id: int}|null
     */
    public function verify(string $token): ?array
    {
        $parts = explode('.', $token);

        if (count($parts) !== 2 || ! hash_equals($this->sign($parts[0]), $parts[1])) {
            return null;
        }

        $data = json_decode($this->decode($parts[0]), true);

        if (! is_array($data) || ! is_int($data['u'] ?? null) || ! is_int($data['c'] ?? null) || ! is_int($data['exp'] ?? null)) {
            return null;
        }

        if ($data['exp'] < now()->getTimestamp()) {
            return null;
        }

        return ['user_id' => $data['u'], 'camera_id' => $data['c']];
    }

    private function sign(string $payload): string
    {
        // Clé dérivée : APP_KEY n'est jamais utilisée telle quelle pour ce jeton.
        $key = hash_hmac('sha256', 'live-stream-token', (string) config('app.key'), true);

        return $this->encode(hash_hmac('sha256', $payload, $key, true));
    }

    private function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function decode(string $value): string
    {
        return (string) base64_decode(strtr($value, '-_', '+/'), true);
    }
}
