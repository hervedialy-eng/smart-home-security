<?php

namespace App\Console\Commands;

use App\Enums\MediaStatus;
use App\Models\Media;
use App\Services\AuditLogger;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Applique la durée de conservation : les médias échus et non protégés sont marqués
 * expirés (Frigate efface le fichier de son côté). Une preuve protégée n'est jamais
 * touchée. Le résultat est journalisé, jamais silencieux.
 */
#[Signature('app:media:expire')]
#[Description('Marque expirés les médias dont la durée de conservation est dépassée (hors preuves protégées)')]
class ExpireMedia extends Command
{
    public function handle(AuditLogger $audit): int
    {
        $count = Media::query()
            ->where('protected', false)
            ->whereNull('expired_at')
            ->whereNotNull('retention_until')
            ->where('retention_until', '<', now())
            ->update(['status' => MediaStatus::Expired, 'expired_at' => now()]);

        $audit->record('media.expired', metadata: ['count' => $count]);
        $this->info("{$count} média(s) expiré(s).");

        return self::SUCCESS;
    }
}
