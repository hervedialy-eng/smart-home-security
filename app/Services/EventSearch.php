<?php

namespace App\Services;

use App\Enums\SiteRole;
use App\Models\Event;
use App\Models\User;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Recherche d'événements partagée par l'API et l'interface : limitée aux sites
 * dont l'utilisateur peut voir les images.
 */
class EventSearch
{
    /**
     * @return array<string, mixed>
     */
    public function validate(Request $request): array
    {
        return $request->validate([
            'site_id' => ['nullable', 'integer'],
            'camera_id' => ['nullable', 'integer'],
            'type' => ['nullable', 'string', 'max:32'],
            'review_status' => ['nullable', 'string', 'max:32'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', Rule::in([10, 25, 50, 100])],
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return CursorPaginator<int, Event>
     */
    public function search(User $user, array $filters): CursorPaginator
    {
        return Event::query()
            ->whereIn('site_id', $this->visibleSiteIds($user))
            ->when($filters['site_id'] ?? null, fn ($q, $id) => $q->where('site_id', $id))
            ->when($filters['camera_id'] ?? null, fn ($q, $id) => $q->where('camera_id', $id))
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when($filters['review_status'] ?? null, fn ($q, $s) => $q->where('review_status', $s))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('started_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('started_at', '<=', $to))
            ->with('camera:id,name')
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->cursorPaginate($filters['per_page'] ?? 25)
            ->withQueryString();
    }

    /**
     * @return list<int>
     */
    public function visibleSiteIds(User $user): array
    {
        $roles = array_map(
            fn (SiteRole $role) => $role->value,
            array_values(array_filter(SiteRole::cases(), fn (SiteRole $role) => $role->canViewMedia())),
        );

        return $user->sites()->wherePivotIn('role', $roles)->pluck('sites.id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
    }
}
