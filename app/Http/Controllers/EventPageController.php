<?php

namespace App\Http\Controllers;

use App\Enums\EventReviewStatus;
use App\Http\Resources\EventResource;
use App\Models\Event;
use App\Models\Site;
use App\Services\EventReviewService;
use App\Services\EventSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class EventPageController extends Controller
{
    public function index(Request $request, EventSearch $search): Response
    {
        $user = $request->user();
        $filters = $search->validate($request);
        $events = $search->search($user, $filters);

        return Inertia::render('events/index', [
            'events' => EventResource::collection($events),
            'filters' => [
                'site_id' => $filters['site_id'] ?? null,
                'type' => $filters['type'] ?? null,
                'review_status' => $filters['review_status'] ?? null,
            ],
            'sites' => Site::query()
                ->whereIn('id', $search->visibleSiteIds($user))
                ->orderBy('name')
                ->get(['id', 'name']),
            'statuses' => $this->statuses(EventReviewStatus::cases()),
        ]);
    }

    public function show(Request $request, Event $event): Response
    {
        Gate::authorize('view', $event);
        $user = $request->user();

        // L'alerte correspondante est considérée comme lue.
        $user->unreadNotifications()
            ->where('data->event_id', $event->id)
            ->update(['read_at' => now()]);

        return Inertia::render('events/show', [
            'event' => new EventResource($event->load(['camera:id,name', 'reviewer:id,name', 'media'])),
            'can_review' => $user->can('review', $event),
            'transitions' => $this->statuses($event->review_status->allowedTransitions()),
        ]);
    }

    public function review(Request $request, Event $event, EventReviewService $reviews): RedirectResponse
    {
        Gate::authorize('review', $event);

        $validated = $request->validate([
            'status' => ['required', Rule::enum(EventReviewStatus::class)->except([EventReviewStatus::Detected, EventReviewStatus::Notified])],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $reviews->review($request->user(), $event, EventReviewStatus::from($validated['status']), $validated['note'] ?? null);

        return back()->with('success', 'Incident mis à jour.');
    }

    /**
     * @param  array<int, EventReviewStatus>  $statuses
     * @return list<array{value: string, label: string}>
     */
    private function statuses(array $statuses): array
    {
        return array_values(array_map(fn (EventReviewStatus $s) => ['value' => $s->value, 'label' => $s->label()], $statuses));
    }
}
