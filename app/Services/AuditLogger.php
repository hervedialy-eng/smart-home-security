<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Site;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Point d'entrée unique du journal d'audit. Ne jamais y écrire de secret,
 * de jeton ni de donnée biométrique.
 */
class AuditLogger
{
    public function __construct(private readonly ?Request $request = null) {}

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        string $action,
        ?Model $target = null,
        array $metadata = [],
        ?Site $site = null,
        ?User $actor = null,
    ): AuditLog {
        $actor ??= $this->request?->user();

        return AuditLog::create([
            'site_id' => $site?->id,
            'actor_id' => $actor?->id,
            'action' => $action,
            'target_type' => $target?->getMorphClass(),
            'target_id' => $target?->getKey(),
            'metadata' => $metadata === [] ? null : $metadata,
            'ip_address' => $this->request?->ip(),
            'user_agent' => $this->request ? mb_substr((string) $this->request->userAgent(), 0, 255) : null,
        ]);
    }
}
