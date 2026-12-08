<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\EventResource;
use App\Models\Event;
use App\Services\EventSearch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class EventController extends Controller
{
    public function index(Request $request, EventSearch $search): AnonymousResourceCollection
    {
        return EventResource::collection($search->search($request->user(), $search->validate($request)));
    }

    public function show(Event $event): EventResource
    {
        Gate::authorize('view', $event);

        return new EventResource($event->load(['camera:id,name', 'reviewer:id,name', 'media']));
    }
}
