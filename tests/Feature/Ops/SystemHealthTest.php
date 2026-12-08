<?php

namespace Tests\Feature\Ops;

use App\Enums\SiteRole;
use App\Jobs\SyncDeviceStates;
use App\Models\Camera;
use App\Models\Device;
use App\Models\Site;
use App\Models\User;
use App\Notifications\SystemHealthAlert;
use App\Services\Devices\DeviceGateway;
use App\Services\Devices\FakeGateway;
use App\Services\Frigate\MessageHandler;
use App\Services\Health\HealthRegistry;
use App\Services\Health\HealthStatus;
use App\Services\Health\SystemHealth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Testing\Fakes\NotificationFake;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

class SystemHealthTest extends TestCase
{
    use RefreshDatabase;

    private string $statusFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->statusFile = sys_get_temp_dir().'/backup-status-'.bin2hex(random_bytes(4)).'.json';
        // L'espace libre de la machine de test ne doit pas influencer les scénarios.
        config([
            'smarthome.backup.status_file' => $this->statusFile,
            'smarthome.health.disk_warning_percent' => 0,
            'smarthome.health.disk_critical_percent' => 0,
        ]);
    }

    protected function tearDown(): void
    {
        @unlink($this->statusFile);
        parent::tearDown();
    }

    private function componentStatus(string $key): HealthStatus
    {
        foreach (app(SystemHealth::class)->check(Site::query()->pluck('id')->map(fn ($id) => (int) $id)->all()) as $component) {
            if ($component->key === $key) {
                return $component->status;
            }
        }

        $this->fail("Composant {$key} absent");
    }

    private function healthy(): void
    {
        app(HealthRegistry::class)->heartbeat('mqtt_listener');
        app(HealthRegistry::class)->report('home_assistant', true);
        Cache::forever(MessageHandler::AVAILABILITY_CACHE_KEY, ['state' => 'online', 'at' => now()->toIso8601String()]);
        file_put_contents($this->statusFile, json_encode(['ok' => true, 'finished_at' => now()->subHour()->toIso8601String()]));
    }

    public function test_core_components_report_ok_when_everything_runs()
    {
        $this->healthy();

        foreach (['database', 'cache', 'queue', 'mqtt_listener', 'frigate', 'home_assistant', 'backup', 'camera_sync'] as $key) {
            $this->assertSame(HealthStatus::Ok, $this->componentStatus($key), $key);
        }
    }

    public function test_stale_listener_failed_or_old_backup_and_offline_frigate_are_detected()
    {
        $this->healthy();
        $this->travel(5)->minutes();
        $this->assertSame(HealthStatus::Down, $this->componentStatus('mqtt_listener'));

        file_put_contents($this->statusFile, json_encode(['ok' => false, 'finished_at' => now()->toIso8601String()]));
        $this->assertSame(HealthStatus::Down, $this->componentStatus('backup'));

        file_put_contents($this->statusFile, json_encode(['ok' => true, 'finished_at' => now()->subHours(30)->toIso8601String()]));
        $this->assertSame(HealthStatus::Degraded, $this->componentStatus('backup'));

        app(MessageHandler::class)->handle('frigate/available', 'offline');
        $this->assertSame(HealthStatus::Down, $this->componentStatus('frigate'));
    }

    public function test_admins_are_alerted_after_two_failed_checks_then_once_on_recovery()
    {
        Notification::fake();
        $this->healthy();
        $site = Site::factory()->create();
        $admin = User::factory()->create();
        $viewer = User::factory()->create();
        $site->addMember($admin, SiteRole::Admin);
        $site->addMember($viewer, SiteRole::Viewer);

        app(MessageHandler::class)->handle('frigate/available', 'offline');
        $this->artisan('app:health:check');
        Notification::assertNothingSent();

        $this->artisan('app:health:check');
        $this->artisan('app:health:check');
        Notification::assertSentToTimes($admin, SystemHealthAlert::class, 1);
        Notification::assertNotSentTo($viewer, SystemHealthAlert::class);

        app(MessageHandler::class)->handle('frigate/available', 'online');
        $this->artisan('app:health:check');
        $this->artisan('app:health:check');
        Notification::assertSentToTimes($admin, SystemHealthAlert::class, 2);
        $this->assertDatabaseHas('audit_logs', ['action' => 'health.changed']);
    }

    public function test_health_page_is_reserved_to_admins()
    {
        $site = Site::factory()->create();
        $admin = User::factory()->withTwoFactor()->create();
        $viewer = User::factory()->withTwoFactor()->create();
        $site->addMember($admin, SiteRole::Admin);
        $site->addMember($viewer, SiteRole::Viewer);

        $this->actingAsVerified($admin)->get('/health')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('health/index')->has('components', 9));
        $this->actingAsVerified($viewer)->get('/health')->assertForbidden();
    }

    public function test_device_states_are_synchronised_from_home_assistant()
    {
        $site = Site::factory()->create();
        $light = Device::factory()->create(['site_id' => $site->id, 'entity_ref' => 'light.salon']);
        $gone = Device::factory()->create(['site_id' => $site->id, 'entity_ref' => 'light.garage']);
        $gateway = app(DeviceGateway::class);
        $this->assertInstanceOf(FakeGateway::class, $gateway);
        $gateway->states = ['light.salon' => 'on'];

        (new SyncDeviceStates)->handle($gateway, app(HealthRegistry::class));

        $this->assertSame('on', $light->fresh()->status);
        $this->assertNotNull($light->fresh()->last_seen_at);
        $this->assertSame('missing', $gone->fresh()->status);
        $this->assertSame(HealthStatus::Ok, $this->componentStatus('home_assistant'));

        $gateway->unreachable = true;
        (new SyncDeviceStates)->handle($gateway, app(HealthRegistry::class));
        $this->assertSame(HealthStatus::Down, $this->componentStatus('home_assistant'));
        $this->assertSame('on', $light->fresh()->status);
    }

    private function mismatchedCamera(Site $site): Camera
    {
        $camera = Camera::factory()->create(['site_id' => $site->id]);
        $camera->forceFill([
            'frigate_desired' => ['detect' => true, 'recordings' => true, 'snapshots' => true],
            'frigate_reported' => ['detect' => false, 'recordings' => true, 'snapshots' => true],
            'frigate_requested_at' => now()->subMinutes(10),
            'frigate_reported_at' => now(),
        ])->save();
        $this->assertSame('mismatch', $camera->fresh()->frigateSyncState());

        return $camera;
    }

    public function test_camera_health_is_isolated_between_sites()
    {
        Notification::fake();
        $this->healthy();
        $siteA = Site::factory()->create();
        $siteB = Site::factory()->create();
        $adminA = User::factory()->withTwoFactor()->create();
        $adminB = User::factory()->withTwoFactor()->create();
        $siteA->addMember($adminA, SiteRole::Admin);
        $siteB->addMember($adminB, SiteRole::Admin);
        $this->mismatchedCamera($siteB);

        $cameraSync = fn (Assert $page) => $page->component('health/index')
            ->where('components.5.key', 'camera_sync');
        $this->actingAsVerified($adminA)->get('/health')->assertOk()
            ->assertInertia(fn (Assert $page) => $cameraSync($page)->where('components.5.status', 'ok'));
        $this->actingAsVerified($adminB)->get('/health')->assertOk()
            ->assertInertia(fn (Assert $page) => $cameraSync($page)->where('components.5.status', 'down'));

        $this->artisan('app:health:check');
        $this->artisan('app:health:check');
        Notification::assertSentToTimes($adminB, SystemHealthAlert::class, 1);
        Notification::assertNotSentTo($adminA, SystemHealthAlert::class);
    }

    public function test_a_failing_dependency_does_not_abort_the_scan()
    {
        $this->healthy();
        Cache::shouldReceive('get')->andThrow(new RuntimeException('redis indisponible'));
        Cache::shouldReceive('put')->andThrow(new RuntimeException('redis indisponible'));

        $components = app(SystemHealth::class)->platform();

        $this->assertCount(8, $components);
        $byKey = collect($components)->keyBy('key');
        $this->assertSame(HealthStatus::Down, $byKey['cache']->status);
        $this->assertSame(HealthStatus::Unknown, $byKey['mqtt_listener']->status);
    }

    public function test_an_alert_that_could_not_be_delivered_is_retried()
    {
        $this->healthy();
        $site = Site::factory()->create();
        $admin = User::factory()->create();
        $site->addMember($admin, SiteRole::Admin);
        app(MessageHandler::class)->handle('frigate/available', 'offline');

        Notification::shouldReceive('send')->twice()->andThrow(new RuntimeException('push indisponible'));
        $this->artisan('app:health:check');
        $this->artisan('app:health:check');
        $this->artisan('app:health:check');
        $this->assertNull(Cache::get('health.alerted.frigate'));

        Notification::swap(new NotificationFake);
        $this->artisan('app:health:check');
        Notification::assertSentToTimes($admin, SystemHealthAlert::class, 1);
        $this->assertSame('down', Cache::get('health.alerted.frigate'));
    }
}
