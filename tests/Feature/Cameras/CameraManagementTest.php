<?php

namespace Tests\Feature\Cameras;

use App\Enums\CameraSource;
use App\Enums\SiteRole;
use App\Jobs\SyncFrigateConfig;
use App\Models\Camera;
use App\Models\Event;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CameraManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    /**
     * @return array{0: Site, 1: User}
     */
    private function siteWith(SiteRole $role): array
    {
        $site = Site::factory()->create();
        $user = User::factory()->withTwoFactor()->create();
        $site->addMember($user, $role);

        return [$site, $user];
    }

    public function test_admin_sees_cameras_of_their_sites_only()
    {
        [$site, $admin] = $this->siteWith(SiteRole::Admin);
        Camera::factory()->create(['site_id' => $site->id, 'name' => 'Entrée']);
        Camera::factory()->create(); // autre site

        $this->actingAsVerified($admin)
            ->get('/cameras')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('cameras/index')
                ->has('cameras', 1)
                ->where('cameras.0.name', 'Entrée'));
    }

    public function test_non_admins_cannot_manage_cameras()
    {
        [$site, $operator] = $this->siteWith(SiteRole::Operator);
        $camera = Camera::factory()->create(['site_id' => $site->id]);

        $this->actingAsVerified($operator)->get('/cameras')->assertForbidden();
        $this->actingAsVerified($operator)->get('/cameras/create')->assertForbidden();
        $this->actingAsVerified($operator)->post('/cameras', [
            'site_id' => $site->id, 'name' => 'X', 'source_type' => 'test',
        ])->assertForbidden();
        $this->actingAsVerified($operator)->patch("/cameras/{$camera->id}/toggle")->assertForbidden();
        $this->actingAsVerified($operator)->delete("/cameras/{$camera->id}")->assertForbidden();
        $this->assertTrue($camera->fresh()->enabled);
    }

    public function test_admin_of_another_site_cannot_touch_the_camera()
    {
        [, $admin] = $this->siteWith(SiteRole::Admin);
        $foreign = Camera::factory()->create(['source_type' => CameraSource::Rtsp, 'source_url' => 'rtsp://u:secret@192.168.1.20/live']);

        $this->actingAsVerified($admin)->get("/cameras/{$foreign->id}/edit")->assertForbidden();
        $this->actingAsVerified($admin)->put("/cameras/{$foreign->id}", ['name' => 'Pirate', 'source_type' => 'test'])->assertForbidden();
        $this->actingAsVerified($admin)->patch("/cameras/{$foreign->id}/toggle")->assertForbidden();
        $this->actingAsVerified($admin)->delete("/cameras/{$foreign->id}")->assertForbidden();
        $this->actingAsVerified($admin)->post('/cameras', [
            'site_id' => $foreign->site_id, 'name' => 'Intrus', 'source_type' => 'test',
        ])->assertSessionHasErrors('site_id');

        $this->assertNotSame('Pirate', $foreign->fresh()->name);
        $this->assertSame(1, Camera::count());
    }

    public function test_requires_second_factor()
    {
        [, $admin] = $this->siteWith(SiteRole::Admin);

        $this->actingAs($admin)->get('/cameras')->assertRedirect();
    }

    public function test_admin_adds_a_phone_camera_with_an_encrypted_masked_url()
    {
        [$site, $admin] = $this->siteWith(SiteRole::Admin);

        $this->actingAsVerified($admin)->post('/cameras', [
            'site_id' => $site->id,
            'name' => 'Téléphone entrée',
            'source_type' => 'rtsp',
            'source_url' => 'rtsp://admin:MotDePasse9@192.168.1.42:8554/live',
        ])->assertRedirect('/cameras');

        $camera = Camera::sole();
        $this->assertSame('telephone_entree', $camera->frigate_name);
        $this->assertSame('rtsp://admin:MotDePasse9@192.168.1.42:8554/live', $camera->source_url);
        $this->assertSame('rtsp://admin:••••@192.168.1.42:8554/live', $camera->maskedSourceUrl());

        // Chiffrée en base, absente du journal d'audit.
        $this->assertStringNotContainsString('MotDePasse9', (string) DB::table('cameras')->value('source_url'));
        $this->assertStringNotContainsString('MotDePasse9', (string) DB::table('audit_logs')->get()->toJson());
        $this->assertDatabaseHas('audit_logs', ['action' => 'camera.created', 'site_id' => $site->id]);
        Queue::assertPushed(SyncFrigateConfig::class);

        $this->actingAsVerified($admin)->get('/cameras')
            ->assertInertia(fn (Assert $page) => $page
                ->where('cameras.0.source_url_masked', 'rtsp://admin:••••@192.168.1.42:8554/live'))
            ->assertDontSee('MotDePasse9');
    }

    public function test_frigate_names_stay_unique()
    {
        [$site, $admin] = $this->siteWith(SiteRole::Admin);
        Camera::factory()->create(['frigate_name' => 'bureau']);

        $this->actingAsVerified($admin)->post('/cameras', [
            'site_id' => $site->id, 'name' => 'Bureau', 'source_type' => 'mac_webcam',
        ])->assertRedirect('/cameras');

        $this->assertDatabaseHas('cameras', ['site_id' => $site->id, 'frigate_name' => 'bureau_2', 'source_type' => 'mac_webcam']);
    }

    /**
     * @return array<string, array{0: string|null}>
     */
    public static function invalidUrls(): array
    {
        return [
            'vide' => [null],
            'http' => ['http://192.168.1.10/video'],
            'service interne' => ['rtsp://mysql:3306/x'],
            'boucle locale' => ['rtsp://127.0.0.1:8554/salon'],
            'paramètre go2rtc' => ['rtsp://192.168.1.10/live#backchannel=1'],
            'variable Frigate' => ['rtsp://{FRIGATE_MQTT_PASSWORD}@192.168.1.10/live'],
            'espace' => ['rtsp://192.168.1.10/a b'],
            'arobase dans le mot de passe' => ['rtsp://admin:pa@ss@192.168.1.10/live'],
        ];
    }

    #[DataProvider('invalidUrls')]
    public function test_rejects_invalid_stream_urls(?string $url)
    {
        [$site, $admin] = $this->siteWith(SiteRole::Admin);

        $this->actingAsVerified($admin)->post('/cameras', [
            'site_id' => $site->id, 'name' => 'Cam', 'source_type' => 'rtsp', 'source_url' => $url,
        ])->assertSessionHasErrors('source_url');

        $this->assertSame(0, Camera::count());
    }

    public function test_empty_url_on_update_keeps_the_stored_one()
    {
        [$site, $admin] = $this->siteWith(SiteRole::Admin);
        $camera = Camera::factory()->create([
            'site_id' => $site->id, 'source_type' => CameraSource::Rtsp, 'source_url' => 'rtsp://u:p@192.168.1.5/live',
        ]);

        $this->actingAsVerified($admin)->put("/cameras/{$camera->id}", [
            'name' => 'Renommée', 'source_type' => 'rtsp', 'source_url' => '', 'enabled' => false,
        ])->assertRedirect('/cameras');

        $camera->refresh();
        $this->assertSame('Renommée', $camera->name);
        $this->assertSame('rtsp://u:p@192.168.1.5/live', $camera->source_url);
        $this->assertFalse($camera->enabled);
    }

    public function test_switching_away_from_rtsp_forgets_the_url()
    {
        [$site, $admin] = $this->siteWith(SiteRole::Admin);
        $camera = Camera::factory()->create([
            'site_id' => $site->id, 'source_type' => CameraSource::Rtsp, 'source_url' => 'rtsp://u:p@192.168.1.5/live',
        ]);

        $this->actingAsVerified($admin)->put("/cameras/{$camera->id}", [
            'name' => 'Webcam', 'source_type' => 'mac_webcam',
        ])->assertRedirect('/cameras');

        $this->assertNull($camera->fresh()->source_url);
        $this->assertSame(CameraSource::MacWebcam, $camera->fresh()->source_type);
    }

    public function test_toggle_disables_and_clears_expected_frigate_state()
    {
        [$site, $admin] = $this->siteWith(SiteRole::Admin);
        $camera = Camera::factory()->create(['site_id' => $site->id]);
        $camera->forceFill(['frigate_desired' => ['detect' => true]])->save();

        $this->actingAsVerified($admin)->patch("/cameras/{$camera->id}/toggle")->assertRedirect();

        $this->assertFalse($camera->fresh()->enabled);
        $this->assertNull($camera->fresh()->frigate_desired);
        $this->assertDatabaseHas('audit_logs', ['action' => 'camera.disabled']);
        Queue::assertPushed(SyncFrigateConfig::class);
    }

    public function test_disabled_cameras_are_hidden_from_live_page()
    {
        [$site, $admin] = $this->siteWith(SiteRole::Admin);
        Camera::factory()->create(['site_id' => $site->id, 'enabled' => false]);

        $this->actingAsVerified($admin)->get('/live')
            ->assertInertia(fn (Assert $page) => $page->has('cameras', 0));
    }

    public function test_camera_with_events_cannot_be_deleted()
    {
        [$site, $admin] = $this->siteWith(SiteRole::Admin);
        $camera = Camera::factory()->create(['site_id' => $site->id]);
        Event::factory()->create(['camera_id' => $camera->id]);

        $this->actingAsVerified($admin)->delete("/cameras/{$camera->id}")->assertRedirect();

        $this->assertModelExists($camera);
        $this->assertSame(1, Event::count());
    }

    public function test_camera_without_events_is_deleted()
    {
        [$site, $admin] = $this->siteWith(SiteRole::Admin);
        $camera = Camera::factory()->create(['site_id' => $site->id]);

        $this->actingAsVerified($admin)->delete("/cameras/{$camera->id}")->assertRedirect('/cameras');

        $this->assertModelMissing($camera);
        $this->assertDatabaseHas('audit_logs', ['action' => 'camera.deleted', 'site_id' => $site->id]);
        Queue::assertPushed(SyncFrigateConfig::class);
    }
}
