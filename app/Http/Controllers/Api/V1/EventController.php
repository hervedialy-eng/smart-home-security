<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\SiteRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\EventResource;
use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class EventController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'site_id' => ['nullable', 'integer'],
            'camera_id' => ['nullable', 'integer'],
            'type' => ['nullable', 'string', 'max:32'],
            'review_status' => ['nullable', 'string', 'max:32'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', Rule::in([10, 25, 50, 100])],
        ]);

        // Seuls les sites dont l'utilisateur peut voir les images.
        $siteIds = $request->user()->sites()
            ->wherePivotIn('role', array_map(
                fn (SiteRole $role) => $role->value,
                array_filter(SiteRole::cases(), fn (SiteRole $role) => $role->canViewMedia()),
            ))
            ->pluck('sites.id');

        $events = Event::query()
            ->whereIn('site_id', $siteIds)
            ->when($validated['site_id'] ?? null, fn ($q, $id) => $q->where('site_id', $id))
            ->when($validated['camera_id'] ?? null, fn ($q, $id) => $q->where('camera_id', $id))
            ->when($validated['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when($validated['review_status'] ?? null, fn ($q, $s) => $q->where('review_status', $s))
            ->when($validated['from'] ?? null, fn ($q, $from) => $q->where('started_at', '>=', $from))
            ->when($validated['to'] ?? null, fn ($q, $to) => $q->where('started_at', '<=', $to))
            ->with('camera:id,name')
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->cursorPaginate($validated['per_page'] ?? 25);

        return EventResource::collection($events);
    }

    public function show(Event $event): EventResource
    {
        Gate::authorize('view', $event);

        return new EventResource($event->load('camera:id,name'));
    }
}
