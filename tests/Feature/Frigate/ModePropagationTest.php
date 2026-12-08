<?php

namespace Tests\Feature\Frigate;

use App\Enums\SiteMode;
use App\Enums\SiteRole;
use App\Jobs\PropagateSiteMode;
use App\Models\Camera;
use App\Models\Site;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Frigate\MessageHandler;
use App\Services\Mqtt\FakePublisher;
use App\Services\Mqtt\Publisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ModePropagationTest extends TestCase
{
    use RefreshDatabase;

    private function publisher(): FakePublisher
    {
        $publisher = app(Publisher::class);
        $this->assertInstanceOf(FakePublisher::class, $publisher);

        return $publisher;
    }

    /**
     * @return array{0: Site, 1: User}
     */
    private function siteWithCamera(): array
    {
        $site = Site::factory()->create(['mode' => SiteMode::Home]);
        Camera::factory()->create(['site_id' => $site->id, 'frigate_name' => 'entree']);
        $user = User::factory()->withTwoFactor()->create();
        $site->addMember($user, SiteRole::Operator);

        return [$site, $user];
    }

    public function test_privacy_mode_turns_off_detection_recording_and_snapshots()
    {
        [$site, $user] = $this->siteWithCamera();

        $this->actingAsVerified($user)->putJson("/api/v1/sites/{$site->id}/mode", ['mode' => 'privacy'])->assertOk();

        $this->assertSame([
            ['topic' => 'frigate/entree/detect/set', 'payload' => 'OFF', 'retain' => false],
            ['topic' => 'frigate/entree/recordings/set', 'payload' => 'OFF', 'retain' => false],
            ['topic' => 'frigate/entree/snapshots/set', 'payload' => 'OFF', 'retain' => false],
        ], $this->publisher()->published);
        $this->assertSame('pending', Camera::sole()->frigateSyncState());
        $this->assertDatabaseHas('audit_logs', ['action' => 'frigate.mode_sent', 'site_id' => $site->id]);
    }

    public function test_sync_is_confirmed_only_by_frigate_state_messages()
    {
        [$site, $user] = $this->siteWithCamera();
        $this->actingAsVerified($user)->putJson("/api/v1/sites/{$site->id}/mode", ['mode' => 'away']);
        $handler = app(MessageHandler::class);

        $handler->handle('frigate/entree/detect/state', 'ON');
        $handler->handle('frigate/entree/recordings/state', 'ON');
        $this->assertSame('pending', Camera::sole()->frigateSyncState());

        $handler->handle('frigate/entree/snapshots/state', 'OFF');
        $this->assertSame('mismatch', Camera::sole()->frigateSyncState());

        $handler->handle('frigate/entree/snapshots/state', 'ON');
        $this->assertSame('synced', Camera::sole()->frigateSyncState());
    }

    public function test_invalid_state_messages_are_ignored()
    {
        $this->siteWithCamera();
        $handler = app(MessageHandler::class);

        $handler->handle('frigate/entree/detect/state', 'peut-être');
        $handler->handle('frigate/../detect/state', 'ON');
        $handler->handle('frigate/entree/motion/state', 'ON');

        $this->assertNull(Camera::sole()->frigate_reported);
    }

    public function test_a_stale_propagation_is_skipped_when_the_mode_changed_again()
    {
        [$site] = $this->siteWithCamera();
        $site->forceFill(['mode' => SiteMode::Away])->save();

        (new PropagateSiteMode($site->id, SiteMode::Privacy))->handle($this->publisher(), app(AuditLogger::class));

        $this->assertSame([], $this->publisher()->published);
    }

    public function test_propagation_is_queued_on_the_critical_queue()
    {
        Queue::fake();
        [$site, $user] = $this->siteWithCamera();

        $this->actingAsVerified($user)->putJson("/api/v1/sites/{$site->id}/mode", ['mode' => 'night']);

        Queue::assertPushedOn('critical', PropagateSiteMode::class);
    }
}
