<?php

namespace Tests\Feature\Cameras;

use App\Enums\CameraSource;
use App\Jobs\PropagateSiteMode;
use App\Models\Camera;
use App\Services\Frigate\ConfigBuilder;
use App\Services\Frigate\ConfigSync;
use App\Services\Frigate\MessageHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

class FrigateConfigSyncTest extends TestCase
{
    use RefreshDatabase;

    private function cameras(): void
    {
        Camera::factory()->create(['frigate_name' => 'salon', 'source_type' => CameraSource::Test]);
        Camera::factory()->create(['frigate_name' => 'bureau', 'source_type' => CameraSource::MacWebcam]);
        Camera::factory()->create([
            'frigate_name' => 'telephone', 'source_type' => CameraSource::Rtsp,
            'source_url' => 'rtsp://moi:secret@192.168.1.42:8554/live', 'enabled' => false,
        ]);
    }

    public function test_builds_streams_and_cameras_from_the_platform()
    {
        $this->cameras();

        $config = Yaml::parse(app(ConfigBuilder::class)->build());

        // Partie fixe reprise de infra/frigate/base.yml (secret jamais en clair).
        $this->assertSame('{FRIGATE_MQTT_PASSWORD}', $config['mqtt']['password']);
        $this->assertSame('openvino', $config['detectors']['ov_0']['type']);

        $this->assertSame(['ffmpeg:virtual?video=testsrc&size=1280x720#video=h264'], $config['go2rtc']['streams']['salon']);
        $this->assertArrayHasKey('salon_sub', $config['go2rtc']['streams']);
        $this->assertSame(['rtsp://host.docker.internal:8554/webcam-mac'], $config['go2rtc']['streams']['bureau']);
        $this->assertSame(['rtsp://moi:secret@192.168.1.42:8554/live'], $config['go2rtc']['streams']['telephone']);

        $this->assertTrue($config['cameras']['bureau']['enabled']);
        $this->assertFalse($config['cameras']['telephone']['enabled']);
        $this->assertSame('rtsp://127.0.0.1:8554/bureau', $config['cameras']['bureau']['ffmpeg']['inputs'][0]['path']);
        $this->assertSame(['record', 'detect'], $config['cameras']['bureau']['ffmpeg']['inputs'][0]['roles']);
        $this->assertSame(['detect'], $config['cameras']['salon']['ffmpeg']['inputs'][1]['roles']);
    }

    public function test_generated_substream_never_overwrites_another_camera()
    {
        Camera::factory()->create(['frigate_name' => 'salon', 'source_type' => CameraSource::Test]);
        Camera::factory()->create([
            'frigate_name' => 'salon_sub', 'source_type' => CameraSource::Rtsp,
            'source_url' => 'rtsp://192.168.1.50/live',
        ]);

        $config = Yaml::parse(app(ConfigBuilder::class)->build());

        $this->assertSame(['rtsp://192.168.1.50/live'], $config['go2rtc']['streams']['salon_sub']);
        $this->assertSame('rtsp://127.0.0.1:8554/salon_sub2', $config['cameras']['salon']['ffmpeg']['inputs'][1]['path']);
    }

    public function test_frigate_coming_online_reapplies_site_modes()
    {
        Queue::fake();
        Camera::factory()->create();
        $handler = app(MessageHandler::class);

        $handler->handle('frigate/available', 'offline');
        $handler->handle('frigate/available', 'online');
        $handler->handle('frigate/available', 'online'); // message répété : pas de nouvel envoi

        Queue::assertPushed(PropagateSiteMode::class, 1);
    }

    public function test_redact_hides_stream_passwords()
    {
        $this->assertSame(
            'url: rtsp://moi:••••@192.168.1.42/live',
            ConfigBuilder::redact('url: rtsp://moi:secret@192.168.1.42/live'),
        );
        $this->assertSame(
            'rtsp://moi:••••@192.168.1.42/live',
            ConfigBuilder::redact('rtsp://moi:pa@ss@192.168.1.42/live'),
        );
        $this->assertSame('rtsp://moi:••••@192.168.1.42/live', Camera::maskUrl('rtsp://moi:pa@ss@192.168.1.42/live'));
    }

    public function test_applies_config_through_frigate_api_and_reapplies_modes()
    {
        Queue::fake();
        Http::fake(['frigate:5000/api/config/save*' => Http::response(['success' => true])]);
        $this->cameras();

        $result = app(ConfigSync::class)->apply();

        $this->assertSame('applied', $result['status']);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'config/save?save_option=restart')
            && str_contains($r->body(), 'host.docker.internal:8554/webcam-mac'));
        Queue::assertPushed(PropagateSiteMode::class);
        $this->assertSame('applied', app(ConfigSync::class)->lastResult()['status']);
    }

    public function test_frigate_rejection_is_reported_without_passwords()
    {
        Http::fake(['*' => Http::response(['success' => false, 'message' => 'Config Error: bad rtsp://moi:secret@192.168.1.42/live'], 400)]);
        $this->cameras();

        $result = app(ConfigSync::class)->apply();

        $this->assertSame('error', $result['status']);
        $this->assertStringContainsString('Config Error', $result['message']);
        $this->assertStringNotContainsString('secret', $result['message']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'frigate.config_rejected']);
    }

    public function test_writes_the_file_when_frigate_is_down()
    {
        Http::fake(fn () => throw new ConnectionException('down'));
        $path = sys_get_temp_dir().'/frigate-config-test-'.uniqid().'.yml';
        config(['smarthome.frigate.config_path' => $path]);
        $this->cameras();

        $result = app(ConfigSync::class)->apply();

        $this->assertSame('pending', $result['status']);
        $this->assertFileExists($path);
        $this->assertStringContainsString('webcam-mac', (string) file_get_contents($path));
        @unlink($path);
    }

    public function test_reports_error_when_frigate_is_down_and_no_file_is_configured()
    {
        Http::fake(fn () => throw new ConnectionException('down'));

        $this->assertSame('error', app(ConfigSync::class)->apply()['status']);
    }
}
