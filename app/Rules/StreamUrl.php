<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Adresse de flux acceptée pour une caméra réseau ou un téléphone :
 * rtsp:// ou rtsps:// vers une adresse IP ou un nom de domaine (avec un point).
 * Les noms courts (mysql, redis, frigate…) et les adresses de la machine elle-même sont
 * refusés : une caméra n'est jamais un service interne de la plateforme.
 */
class StreamUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || strlen($value) > 500) {
            $fail('L\'adresse du flux est invalide.');

            return;
        }

        if (! preg_match('#^rtsps?://#i', $value)) {
            $fail('L\'adresse doit commencer par rtsp:// (elle est affichée par l\'application de la caméra ou du téléphone).');

            return;
        }

        // Espaces, guillemets, « # » (paramètres go2rtc) et accolades (variables Frigate) interdits.
        if (preg_match('/[\s"\'#{}\\\\]/', $value)) {
            $fail('L\'adresse contient un caractère non autorisé (espace, guillemet, #, { ou }).');

            return;
        }

        // Un seul « @ » avant le chemin : un « @ » dans le mot de passe doit être écrit %40.
        $authority = (string) preg_replace('#^rtsps?://([^/]*).*$#i', '$1', $value);
        if (substr_count($authority, '@') > 1) {
            $fail('Le mot de passe contient « @ » : remplacez-le par %40 dans l\'adresse.');

            return;
        }

        $host = parse_url($value, PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            $fail('L\'adresse ne contient pas d\'adresse IP ou de nom d\'appareil.');

            return;
        }

        $host = trim($host, '[]');
        $isIp = filter_var($host, FILTER_VALIDATE_IP) !== false;

        if (! $isIp && ! str_contains($host, '.')) {
            $fail('Indiquez l\'adresse IP de l\'appareil (par exemple 192.168.1.25).');

            return;
        }

        if ($isIp && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_RES_RANGE) === false) {
            $fail('Cette adresse IP ne peut pas être une caméra (adresse réservée ou locale à la machine).');
        }
    }
}
