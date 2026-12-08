<?php

namespace App\Enums;

enum MediaKind: string
{
    case Snapshot = 'snapshot';
    case Clip = 'clip';

    public function contentType(): string
    {
        return match ($this) {
            self::Snapshot => 'image/jpeg',
            self::Clip => 'video/mp4',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Snapshot => 'Capture',
            self::Clip => 'Clip vidéo',
        };
    }
}
