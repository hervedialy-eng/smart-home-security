<?php

namespace Tests\Feature\Api;

use App\Enums\AlertDeliveryState;
use App\Enums\EventReviewStatus;
use App\Enums\MediaKind;
use App\Enums\SiteRole;
use App\Jobs\RetainEvidenceInFrigate;
use App\Models\AlertDelivery;
use App\Models\Camera;
use App\Models\Event;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class EventReviewTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: Event, 1: User}
     */
    private function eventFor(SiteRole $role, EventReviewStatus $status = EventReviewStatus::Notified): array
    {
        $site = Site::factory()->create();
        $camera = Camera::factory()->create(['site_id' => $site->id]);
        $event = Event::factory()->create(['camera_id' => $camera->id]);
        $event->forceFill(['review_status' => $status])->save();
        $user = User::factory()->withTwoFactor()->create();
        $site->addMember($user, $role);

        return [$event, $user];
    }

    public function test_operator_confirms_an_intrusion_which_protects_its_media()
    {
        Queue::fake([RetainEvidenceInFrigate::class]);
        [$event, $user] = $this->eventFor(SiteRole::Operator);
        $event->media()->create(['kind' => MediaKind::Clip, 'uri' => 'events/a/clip.mp4']);
        $delivery = AlertDelivery::create([
            'event_id' => $event->id, 'user_id' => $user->id, 'channel' => 'database', 'state' => AlertDeliveryState::Delivered,
        ]);

        $this->actingAsVerified($user)
            ->patchJson("/api/v1/events/{$event->id}/review", ['status' => 'confirmed', 'note' => 'Portail forcé'])
            ->assertOk()
            ->assertJsonPath('data.review_status', 'confirmed')
            ->assertJsonPath('data.reviewer', $user->name)
            ->assertJsonPath('data.media.0.protected', true);

        $this->assertSame(AlertDeliveryState::Acknowledged, $delivery->fresh()->state);
        $this->assertDatabaseHas('audit_logs', ['action' => 'event.reviewed', 'actor_id' => $user->id, 'target_id' => $event->id]);
    }

    public function test_invalid_transition_is_refused()
    {
        [$event, $user] = $this->eventFor(SiteRole::Admin, EventReviewStatus::Closed);

        $this->actingAsVerified($user)
            ->patchJson("/api/v1/events/{$event->id}/review", ['status' => 'confirmed'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_status_cannot_be_reset_to_detected()
    {
        [$event, $user] = $this->eventFor(SiteRole::Admin);

        $this->actingAsVerified($user)
            ->patchJson("/api/v1/events/{$event->id}/review", ['status' => 'detected'])
            ->assertUnprocessable();
    }

    public function test_viewer_cannot_review()
    {
        [$event, $user] = $this->eventFor(SiteRole::Viewer);

        $this->actingAsVerified($user)
            ->patchJson("/api/v1/events/{$event->id}/review", ['status' => 'false_alarm'])
            ->assertForbidden();
    }

    public function test_member_of_another_site_cannot_review()
    {
        [$event] = $this->eventFor(SiteRole::Admin);
        [, $outsider] = $this->eventFor(SiteRole::Admin);

        $this->actingAsVerified($outsider)
            ->patchJson("/api/v1/events/{$event->id}/review", ['status' => 'false_alarm'])
            ->assertForbidden();
    }
}
