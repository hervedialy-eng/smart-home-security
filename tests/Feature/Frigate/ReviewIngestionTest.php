<?php

namespace Tests\Feature\Frigate;

use App\Enums\EventReviewStatus;
use App\Enums\MediaKind;
use App\Enums\SiteMode;
use App\Enums\SiteRole;
use App\Jobs\SendEventAlert;
use App\Models\AlertDelivery;
use App\Models\Camera;
use App\Models\Event;
use App\Models\Site;
use App\Models\User;
use App\Services\EventReviewService;
use App\Services\Frigate\IngestionOutcome;
use App\Services\Frigate\InvalidFrigateMessage;
use App\Services\Frigate\ReviewIngestor;
use App\Services\Frigate\ReviewMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Event as EventFacade;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReviewIngestionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $after
     * @return array<string, mixed>
     */
    public static function payload(string $type, array $after = []): array
    {
        return [
            'type' => $type,
            'before' => [],
            'after' => array_replace_recursive([
                'id' => '1733650000.123456-abcd12',
                'camera' => 'entree',
                'start_time' => 1733650000.12,
                'end_time' => null,
                'severity' => 'alert',
                'thumb_path' => '/media/frigate/clips/review/thumb.webp',
                'data' => [
                    'detections' => ['1733650000.1-xyz'],
                    'objects' => ['person'],
                    'sub_labels' => ['Jean Dupont'],
                    'zones' => ['portail'],
                    'audio' => [],
                ],
            ], $after),
        ];
    }

    private function ingest(array $payload): IngestionOutcome
    {
        return app(ReviewIngestor::class)->ingest(ReviewMessage::fromPayload($payload));
    }

    private function camera(SiteMode $mode = SiteMode::Away): Camera
    {
        $site = Site::factory()->create(['mode' => $mode]);

        return Camera::factory()->create(['site_id' => $site->id, 'frigate_name' => 'entree']);
    }

    public function test_new_review_creates_an_event_with_snapshot_reference()
    {
        Queue::fake();
        $camera = $this->camera();

        $this->assertSame(IngestionOutcome::Created, $this->ingest(self::payload('new')));

        $event = Event::sole();
        $this->assertSame($camera->site_id, $event->site_id);
        $this->assertSame('alert', $event->type);
        $this->assertSame('person', $event->label);
        $this->assertSame(['portail'], $event->zones);
        $this->assertNull($event->ended_at);
        $this->assertSame(['snapshot'], $event->media->map(fn ($m) => $m->kind->value)->all());
        $this->assertSame('events/1733650000.1-xyz/snapshot.jpg', $event->media->first()->uri);
    }

    public function test_sub_labels_from_face_or_plate_recognition_are_never_stored()
    {
        Queue::fake();
        $this->camera();

        $this->ingest(self::payload('new'));

        $this->assertDatabaseMissing('events', ['label' => 'Jean Dupont']);
        $this->assertStringNotContainsString('Jean Dupont', (string) json_encode(Event::sole()->toArray()));
    }

    public function test_replayed_messages_are_idempotent()
    {
        Queue::fake();
        $this->camera();

        $this->ingest(self::payload('new'));
        $this->ingest(self::payload('new'));
        $this->ingest(self::payload('end', ['end_time' => 1733650030.5]));
        $this->ingest(self::payload('end', ['end_time' => 1733650030.5]));

        $this->assertSame(1, Event::count());
        $this->assertSame(2, Event::sole()->media()->count());
        Queue::assertPushed(SendEventAlert::class, 1);
    }

    public function test_end_message_closes_event_and_references_clip()
    {
        Queue::fake();
        $this->camera();

        $this->ingest(self::payload('new'));
        $this->assertSame(IngestionOutcome::Updated, $this->ingest(self::payload('end', ['end_time' => 1733650030.5])));

        $event = Event::sole();
        $this->assertNotNull($event->ended_at);
        $clip = $event->media()->where('kind', MediaKind::Clip)->sole();
        $this->assertSame('events/1733650000.1-xyz/clip.mp4', $clip->uri);
        $this->assertTrue($clip->retention_until->isSameDay($event->started_at->copy()->addDays(30)));
    }

    public function test_late_update_after_end_is_ignored()
    {
        Queue::fake();
        $this->camera();

        $this->ingest(self::payload('end', ['end_time' => 1733650030.5]));

        $this->assertSame(IngestionOutcome::IgnoredAlreadyEnded, $this->ingest(self::payload('update')));
        $this->assertNotNull(Event::sole()->ended_at);
    }

    public function test_severity_only_escalates_and_alerts_once()
    {
        Queue::fake();
        $this->camera();

        $this->ingest(self::payload('new', ['severity' => 'detection']));
        Queue::assertNotPushed(SendEventAlert::class);

        $this->ingest(self::payload('update', ['severity' => 'alert']));
        $this->ingest(self::payload('update', ['severity' => 'detection']));

        $this->assertSame('alert', Event::sole()->type);
        Queue::assertPushed(SendEventAlert::class, 1);
    }

    public function test_unarmed_site_records_without_alerting()
    {
        Queue::fake();
        $this->camera(SiteMode::Home);

        $this->ingest(self::payload('new'));

        $this->assertSame(1, Event::count());
        Queue::assertNotPushed(SendEventAlert::class);
    }

    public function test_privacy_mode_keeps_nothing()
    {
        Queue::fake();
        $this->camera(SiteMode::Privacy);

        $this->assertSame(IngestionOutcome::IgnoredPrivacyMode, $this->ingest(self::payload('new')));
        $this->assertSame(0, Event::count());
    }

    public function test_unknown_camera_is_ignored()
    {
        Queue::fake();

        $this->assertSame(IngestionOutcome::IgnoredUnknownCamera, $this->ingest(self::payload('new', ['camera' => 'inconnue'])));
        $this->assertSame(0, Event::count());
    }

    public function test_clip_arriving_after_confirmation_is_protected()
    {
        Queue::fake();
        $this->camera();
        $this->ingest(self::payload('new'));

        $event = Event::sole();
        app(EventReviewService::class)->review(User::factory()->create(), $event, EventReviewStatus::Confirmed);
        app(EventReviewService::class)->review(User::factory()->create(), $event->fresh(), EventReviewStatus::Closed);

        $this->ingest(self::payload('end', ['end_time' => 1733650030.5]));

        $this->assertTrue($event->media()->where('kind', MediaKind::Clip)->sole()->protected);
    }

    public function test_alert_job_never_overwrites_a_review_made_during_delivery()
    {
        $camera = $this->camera();
        $camera->site->addMember(User::factory()->create(), SiteRole::Admin);

        // Un opérateur qualifie l'incident pendant que l'alerte part.
        EventFacade::listen(NotificationSent::class, function (NotificationSent $sent) {
            Event::query()->whereKey($sent->notification->event->id)
                ->update(['review_status' => EventReviewStatus::FalseAlarm]);
        });

        $this->ingest(self::payload('new'));

        $this->assertSame(EventReviewStatus::FalseAlarm, Event::sole()->review_status);
    }

    public function test_camera_name_shared_by_two_sites_is_refused()
    {
        Queue::fake();
        $this->camera();
        $this->camera();

        $this->assertSame(IngestionOutcome::IgnoredAmbiguousCamera, $this->ingest(self::payload('new')));
        $this->assertSame(0, Event::count());
    }

    public function test_armed_site_alert_reaches_members_who_may_see_images()
    {
        $camera = $this->camera(SiteMode::Night);
        $admin = User::factory()->create();
        $viewer = User::factory()->create();
        $tech = User::factory()->create();
        $camera->site->addMember($admin, SiteRole::Admin);
        $camera->site->addMember($viewer, SiteRole::Viewer);
        $camera->site->addMember($tech, SiteRole::Maintenance);

        $this->ingest(self::payload('new'));

        $event = Event::sole();
        $this->assertSame(EventReviewStatus::Notified, $event->review_status);
        $this->assertEqualsCanonicalizing([$admin->id, $viewer->id], AlertDelivery::pluck('user_id')->all());
        $this->assertSame(1, $admin->unreadNotifications()->count());
        $this->assertSame(0, $tech->notifications()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'alert.sent', 'target_id' => $event->id]);
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function invalidPayloads(): array
    {
        return [
            'type inconnu' => [['type' => 'delete', 'after' => self::payload('new')['after']]],
            'identifiant avec chemin' => [self::payload('new', ['id' => '../../etc/passwd'])],
            'détection avec chemin' => [self::payload('new', ['data' => ['detections' => ['../x']]])],
            'caméra invalide' => [self::payload('new', ['camera' => 'a b'])],
            'sévérité inconnue' => [self::payload('new', ['severity' => 'critical'])],
            'fin avant début' => [self::payload('end', ['end_time' => 1])],
        ];
    }

    #[DataProvider('invalidPayloads')]
    public function test_invalid_payloads_are_rejected(array $payload)
    {
        $this->expectException(InvalidFrigateMessage::class);

        ReviewMessage::fromPayload($payload);
    }
}
