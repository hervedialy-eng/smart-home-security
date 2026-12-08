<?php

namespace Tests\Feature\Api;

use App\Enums\MediaKind;
use App\Enums\SiteRole;
use App\Models\AuditLog;
use App\Models\Camera;
use App\Models\Event;
use App\Models\Media;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MediaProxyTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: Media, 1: User}
     */
    private function mediaFor(SiteRole $role, MediaKind $kind = MediaKind::Snapshot, ?string $uri = null): array
    {
        $site = Site::factory()->create();
        $camera = Camera::factory()->create(['site_id' => $site->id]);
        $event = Event::factory()->create(['camera_id' => $camera->id]);
        $media = $event->media()->create([
            'kind' => $kind,
            'uri' => $uri ?? ($kind === MediaKind::Snapshot ? 'events/abc.1/snapshot.jpg' : 'events/abc.1/clip.mp4'),
        ]);
        $user = User::factory()->withTwoFactor()->create();
        $site->addMember($user, $role);

        return [$media, $user];
    }

    public function test_viewer_gets_the_snapshot_relayed_from_frigate_and_the_access_is_audited()
    {
        Http::fake(['frigate:5000/api/events/abc.1/snapshot.jpg' => Http::response('JPEGDATA', 200, ['Content-Type' => 'text/html'])]);
        [$media, $user] = $this->mediaFor(SiteRole::Viewer);

        $response = $this->actingAsVerified($user)->get("/api/v1/media/{$media->id}");

        $response->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame('JPEGDATA', $response->streamedContent());
        $this->assertDatabaseHas('audit_logs', ['action' => 'media.viewed', 'actor_id' => $user->id, 'target_id' => $media->id]);
    }

    public function test_range_requests_are_forwarded_and_audited_once_per_viewing()
    {
        Http::fake(['*' => Http::response('PART', 206, ['Content-Range' => 'bytes 100-103/1000', 'Accept-Ranges' => 'bytes'])]);
        [$media, $user] = $this->mediaFor(SiteRole::Admin, MediaKind::Clip);

        $this->actingAsVerified($user)
            ->get("/api/v1/media/{$media->id}", ['Range' => 'bytes=100-103'])
            ->assertStatus(206)
            ->assertHeader('Content-Type', 'video/mp4')
            ->assertHeader('Content-Range', 'bytes 100-103/1000');
        $this->actingAsVerified($user)->get("/api/v1/media/{$media->id}", ['Range' => 'bytes=104-'])->assertStatus(206);

        Http::assertSent(fn (ClientRequest $request) => $request->header('Range') === ['bytes=100-103']);
        $this->assertSame(1, AuditLog::where('action', 'media.viewed')->count());
    }

    public function test_a_tampered_range_header_cannot_skip_the_audit()
    {
        Http::fake(['*' => Http::response('FULL', 200)]);
        [$media, $user] = $this->mediaFor(SiteRole::Admin);

        $this->actingAsVerified($user)->get("/api/v1/media/{$media->id}", ['Range' => 'pas-un-range'])->assertOk();

        Http::assertSent(fn (ClientRequest $request) => $request->header('Range') === []);
        $this->assertDatabaseHas('audit_logs', ['action' => 'media.viewed', 'target_id' => $media->id]);
    }

    public function test_maintenance_profile_and_outsiders_cannot_see_media()
    {
        Http::fake();
        [$media, $tech] = $this->mediaFor(SiteRole::Maintenance);
        [, $outsider] = $this->mediaFor(SiteRole::Admin);

        $this->actingAsVerified($tech)->get("/api/v1/media/{$media->id}")->assertForbidden();
        $this->actingAsVerified($outsider)->get("/api/v1/media/{$media->id}")->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_media_requires_a_verified_second_factor()
    {
        Http::fake();
        [$media, $user] = $this->mediaFor(SiteRole::Admin);

        $this->actingAs($user)->getJson("/api/v1/media/{$media->id}")->assertUnauthorized();
        Http::assertNothingSent();
    }

    public function test_tampered_uri_never_reaches_frigate()
    {
        Http::fake();
        [$media, $user] = $this->mediaFor(SiteRole::Admin, uri: '../config/config.yml');

        $this->withoutExceptionHandling();
        $this->expectException(\InvalidArgumentException::class);

        $this->actingAsVerified($user)->get("/api/v1/media/{$media->id}");
    }

    public function test_frigate_errors_are_not_leaked()
    {
        Http::fake(['*' => Http::response('Traceback secret', 500)]);
        [$media, $user] = $this->mediaFor(SiteRole::Admin);

        $this->actingAsVerified($user)
            ->getJson("/api/v1/media/{$media->id}")
            ->assertStatus(502)
            ->assertExactJson(['message' => 'media_unavailable']);
    }
}
