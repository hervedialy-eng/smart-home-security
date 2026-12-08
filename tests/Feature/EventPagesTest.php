<?php

namespace Tests\Feature;

use App\Enums\EventReviewStatus;
use App\Enums\SiteRole;
use App\Models\Camera;
use App\Models\Event;
use App\Models\Site;
use App\Models\User;
use App\Notifications\IntrusionAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EventPagesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: Event, 1: User}
     */
    private function eventFor(SiteRole $role): array
    {
        $site = Site::factory()->create();
        $camera = Camera::factory()->create(['site_id' => $site->id, 'name' => 'Entrée']);
        $event = Event::factory()->create(['camera_id' => $camera->id]);
        $user = User::factory()->withTwoFactor()->create();
        $site->addMember($user, $role);

        return [$event, $user];
    }

    public function test_events_page_lists_visible_events()
    {
        [$event, $user] = $this->eventFor(SiteRole::Viewer);
        Event::factory()->create(); // autre site

        $this->actingAsVerified($user)
            ->get('/events')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('events/index')
                ->has('events.data', 1)
                ->where('events.data.0.id', $event->id)
                ->where('events.data.0.camera.name', 'Entrée')
                ->has('statuses', count(EventReviewStatus::cases())));
    }

    public function test_detail_page_marks_the_alert_as_read_and_hides_review_from_viewers()
    {
        [$event, $user] = $this->eventFor(SiteRole::Viewer);
        $user->notify(new IntrusionAlert($event->load('camera', 'site')));
        $this->assertSame(1, $user->unreadNotifications()->count());

        $this->actingAsVerified($user)
            ->get("/events/{$event->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('events/show')
                ->where('event.data.id', $event->id)
                ->where('can_review', false));

        $this->assertSame(0, $user->unreadNotifications()->count());
    }

    public function test_operator_reviews_from_the_interface()
    {
        [$event, $user] = $this->eventFor(SiteRole::Operator);

        $this->actingAsVerified($user)
            ->from("/events/{$event->id}")
            ->patch("/events/{$event->id}/review", ['status' => 'false_alarm', 'note' => 'Chat du voisin'])
            ->assertRedirect("/events/{$event->id}");

        $this->assertSame(EventReviewStatus::FalseAlarm, $event->fresh()->review_status);
    }

    public function test_viewer_cannot_review_from_the_interface()
    {
        [$event, $user] = $this->eventFor(SiteRole::Viewer);

        $this->actingAsVerified($user)
            ->patch("/events/{$event->id}/review", ['status' => 'false_alarm'])
            ->assertForbidden();
    }

    public function test_outsider_and_maintenance_cannot_open_an_event()
    {
        [$event] = $this->eventFor(SiteRole::Admin);
        [, $outsider] = $this->eventFor(SiteRole::Admin);
        $tech = User::factory()->withTwoFactor()->create();
        $event->site->addMember($tech, SiteRole::Maintenance);

        $this->actingAsVerified($outsider)->get("/events/{$event->id}")->assertForbidden();
        $this->actingAsVerified($tech)->get("/events/{$event->id}")->assertForbidden();
    }

    public function test_unread_alert_count_is_shared_with_the_interface()
    {
        [$event, $user] = $this->eventFor(SiteRole::Admin);
        $user->notify(new IntrusionAlert($event->load('camera', 'site')));

        $this->actingAsVerified($user)
            ->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page->where('unreadAlerts', 1));
    }
}
