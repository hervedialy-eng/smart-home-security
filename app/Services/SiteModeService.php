<?php

namespace App\Services;

use App\Enums\SiteMode;
use App\Jobs\PropagateSiteMode;
use App\Models\Site;
use App\Models\User;

class SiteModeService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function change(Site $site, SiteMode $mode, User $actor): Site
    {
        $previous = $site->mode;

        if ($previous === $mode) {
            return $site;
        }

        $site->forceFill([
            'mode' => $mode,
            'mode_changed_at' => now(),
            'mode_changed_by' => $actor->id,
        ])->save();

        $this->audit->record('site.mode_changed', $site, [
            'from' => $previous->value,
            'to' => $mode->value,
        ], $site, $actor);

        PropagateSiteMode::dispatch($site->id, $mode)
            ->onQueue(config('smarthome.queues.critical'))
            ->afterCommit();

        return $site;
    }
}
