<?php

namespace App\Enums;

/**
 * Origine du flux d'une caméra, déclarée depuis la page Caméras.
 */
enum CameraSource: string
{
    // Mire générée par go2rtc (aucune caméra réelle).
    case Test = 'test';
    // Webcam du Mac, diffusée en local par scripts/webcam-mac.sh (MediaMTX + ffmpeg).
    case MacWebcam = 'mac_webcam';
    // Caméra IP ou téléphone : adresse rtsp:// fournie par l'administrateur.
    case Rtsp = 'rtsp';

    public function label(): string
    {
        return match ($this) {
            self::Test => 'Mire de test',
            self::MacWebcam => 'Webcam du Mac',
            self::Rtsp => 'Caméra réseau ou téléphone (RTSP)',
        };
    }
}
