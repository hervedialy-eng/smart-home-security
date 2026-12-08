<?php

namespace Tests\Feature\Ops;

use App\Enums\EventReviewStatus;
use App\Enums\MediaKind;
use App\Enums\MediaStatus;
use App\Enums\SiteMode;
use App\Enums\SiteRole;
use App\Jobs\RetainEvidenceInFrigate;
use App\Models\Camera;
use App\Models\Event;
use App\Models\Media;
use App\Models\Site;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\EventReviewService;
use App\Services\Frigate\MediaClient;
use App\Services\Frigate\ReviewIngestor;
use App\Services\Frigate\ReviewMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Frigate\ReviewIngestionTest;
use Tests\TestCase;

class EvidenceRetentionTest extends TestCase
{
    use RefreshDatabase;

    private function eventWithSnapshot(): Event
    {
        $site = Site::factory()->create(['mode' => SiteMode::Home]);
        $camera = Camera::factory()->create(['site_id' => $site->id]);
        $event = Event::factory()->create(['camera_id' => $camera->id]);
        $event->media()->create(['kind' => MediaKind::Snapshot, 'uri' => 'events/det.1/snapshot.jpg']);

        return $event;
    }

    public function test_confirming_an_intrusion_asks_frigate_to_retain_its_files()
    {
        Http::fake(['frigate:5000/api/events/det.1/retain' => Http::response(['success' => true])]);
        $event = $this->eventWithSnapshot();

        app(EventReviewService::class)->review(User::factory()->create(), $event, EventReviewStatus::Confirmed);

        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === 'http://frigate:5000/api/events/det.1/retain');
        $this->assertNotNull(Media::sole()->retained_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'evidence.retained', 'target_id' => $event->id]);
    }

    public function test_retention_is_retried_until_frigate_confirms()
    {
        Http::fake(['*' => Http::response('erreur', 500)]);
        $event = $this->eventWithSnapshot();
        $event->forceFill(['evidence_protected' => true])->save();

        $this->expectException(\RuntimeException::class);

        try {
            (new RetainEvidenceInFrigate($event->id))->handle(app(MediaClient::class), app(AuditLogger::class));
        } finally {
            $this->assertNull(Media::sole()->retained_at);
        }
    }

    public function test_a_clip_arriving_after_confirmation_is_also_retained()
    {
        Queue::fake();
        $site = Site::factory()->create(['mode' => SiteMode::Home]);
        Camera::factory()->create(['site_id' => $site->id, 'frigate_name' => 'entree']);
        $ingestor = app(ReviewIngestor::class);
        $ingestor->ingest(ReviewMessage::fromPayload(ReviewIngestionTest::payload('new')));
        Event::sole()->forceFill(['evidence_protected' => true])->save();

        $ingestor->ingest(ReviewMessage::fromPayload(ReviewIngestionTest::payload('end', ['end_time' => 1733650030.5])));

        Queue::assertPushedOn('media', RetainEvidenceInFrigate::class);
    }

    public function test_expiry_marks_only_unprotected_media_past_retention()
    {
        $event = $this->eventWithSnapshot();
        $old = Media::sole();
        $old->forceFill(['retention_until' => now()->subDay()])->save();
        $protected = $event->media()->create(['kind' => MediaKind::Clip, 'uri' => 'events/det.1/clip.mp4', 'retention_until' => now()->subDay(), 'protected' => true]);
        $other = $this->eventWithSnapshot()->media()->sole();
        $other->forceFill(['retention_until' => now()->addDay()])->save();

        $this->artisan('app:media:expire')->assertSuccessful();

        $this->assertSame(MediaStatus::Expired, $old->fresh()->status);
        $this->assertNull($protected->fresh()->expired_at);
        $this->assertNull($other->fresh()->expired_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'media.expired']);
    }

    public function test_expired_media_is_no_longer_served()
    {
        Http::fake();
        $event = $this->eventWithSnapshot();
        Media::sole()->forceFill(['status' => MediaStatus::Expired, 'expired_at' => now()])->save();
        $user = User::factory()->withTwoFactor()->create();
        $event->site->addMember($user, SiteRole::Admin);

        $this->actingAsVerified($user)->getJson('/api/v1/media/'.Media::sole()->id)->assertStatus(410);
        Http::assertNothingSent();
    }
}
