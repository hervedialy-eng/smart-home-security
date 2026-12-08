<?php

namespace App\Services\Frigate;

enum IngestionOutcome: string
{
    case Created = 'created';
    case Updated = 'updated';
    case IgnoredUnknownCamera = 'ignored_unknown_camera';
    case IgnoredAmbiguousCamera = 'ignored_ambiguous_camera';
    case IgnoredPrivacyMode = 'ignored_privacy_mode';
    case IgnoredAlreadyEnded = 'ignored_already_ended';
}
