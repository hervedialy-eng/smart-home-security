<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\EventReviewStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\EventResource;
use App\Models\Event;
use App\Services\EventReviewService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class EventReviewController extends Controller
{
    public function __invoke(Request $request, Event $event, EventReviewService $reviews): EventResource
    {
        Gate::authorize('review', $event);

        $validated = $request->validate([
            'status' => ['required', Rule::enum(EventReviewStatus::class)->except([EventReviewStatus::Detected, EventReviewStatus::Notified])],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $event = $reviews->review(
            $request->user(),
            $event,
            EventReviewStatus::from($validated['status']),
            $validated['note'] ?? null,
        );

        return new EventResource($event->load(['camera:id,name', 'reviewer:id,name', 'media']));
    }
}
