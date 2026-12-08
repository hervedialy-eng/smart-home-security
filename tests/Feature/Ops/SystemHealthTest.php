<?php

namespace Tests\Feature\Ops;

use App\Enums\SiteRole;
use App\Jobs\SyncDeviceStates;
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
use Inertia\Testing\AssertableInertia as Assert;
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
        foreach (app(SystemHealth::class)->check() as $component) {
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
}
