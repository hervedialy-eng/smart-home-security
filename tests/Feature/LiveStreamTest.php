<?php

namespace Tests\Feature;

use App\Enums\SiteMode;
use App\Enums\SiteRole;
use App\Models\Camera;
use App\Models\Site;
use App\Models\User;
use App\Services\Live\LiveStreamToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LiveStreamTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: Camera, 1: User}
     */
    private function cameraFor(SiteRole $role, SiteMode $mode = SiteMode::Away): array
    {
        $site = Site::factory()->create(['mode' => $mode]);
        $camera = Camera::factory()->create(['site_id' => $site->id, 'frigate_name' => 'entree']);
        $user = User::factory()->withTwoFactor()->create();
        $site->addMember($user, $role);

        return [$camera, $user];
    }

    private function authorize(string $uri): TestResponse
    {
        return $this->call('GET', '/internal/live/authorize', [], [], [], ['LIVE_ORIGINAL_URI' => $uri]);
    }

    public function test_viewer_gets_a_short_live_url_and_the_start_is_audited()
    {
        [$camera, $user] = $this->cameraFor(SiteRole::Viewer);

        $url = $this->actingAsVerified($user)
            ->postJson("/api/v1/cameras/{$camera->id}/live")
            ->assertCreated()
            ->assertJsonPath('data.expires_in', 30)
            ->json('data.url');

        $this->assertStringStartsWith('/live/ws?src=entree&token=', $url);
        $this->assertDatabaseHas('audit_logs', ['action' => 'live.started', 'actor_id' => $user->id, 'target_id' => $camera->id]);
    }

    public function test_live_is_refused_in_privacy_mode_and_to_maintenance()
    {
        [$camera, $user] = $this->cameraFor(SiteRole::Admin, SiteMode::Privacy);
        $this->actingAsVerified($user)->postJson("/api/v1/cameras/{$camera->id}/live")->assertForbidden();

        [$camera, $tech] = $this->cameraFor(SiteRole::Maintenance);
        $this->actingAsVerified($tech)->postJson("/api/v1/cameras/{$camera->id}/live")->assertForbidden();
    }

    public function test_nginx_subrequest_accepts_a_valid_token_for_the_same_user()
    {
        [$camera, $user] = $this->cameraFor(SiteRole::Viewer);
        $url = $this->actingAsVerified($user)->postJson("/api/v1/cameras/{$camera->id}/live")->json('data.url');

        $this->actingAsVerified($user)->authorize($url)->assertNoContent()->assertHeader('X-Live-Src', 'entree');
    }

    public function test_duplicate_source_parameters_are_refused()
    {
        [$camera, $user] = $this->cameraFor(SiteRole::Viewer);
        Camera::factory()->create(['frigate_name' => 'voisin']);
        $token = app(LiveStreamToken::class)->issue($user, $camera);
        $this->actingAsVerified($user);

        $this->authorize("/live/ws?src=voisin&src=entree&token={$token}")->assertForbidden();
        $this->authorize("/live/ws?src=entree&token={$token}&src=voisin")->assertForbidden();
        $this->authorize("/live/ws?src[]=entree&token={$token}")->assertForbidden();
        $this->authorize("/live/ws?token={$token}&src=entree")->assertForbidden();
    }

    public function test_subrequest_refuses_another_user_session()
    {
        [$camera, $user] = $this->cameraFor(SiteRole::Viewer);
        $url = $this->actingAsVerified($user)->postJson("/api/v1/cameras/{$camera->id}/live")->json('data.url');
        $other = User::factory()->withTwoFactor()->create();
        $camera->site->addMember($other, SiteRole::Viewer);

        $this->actingAsVerified($other)->authorize($url)->assertForbidden();
    }

    public function test_subrequest_requires_a_session_with_second_factor()
    {
        [$camera, $user] = $this->cameraFor(SiteRole::Viewer);
        $url = '/live/ws?src=entree&token='.app(LiveStreamToken::class)->issue($user, $camera);

        $this->authorize($url)->assertUnauthorized();
        $this->actingAs($user)->authorize($url)->assertUnauthorized();
    }

    public function test_subrequest_refuses_expired_tampered_or_mismatched_tokens()
    {
        [$camera, $user] = $this->cameraFor(SiteRole::Viewer);
        $token = app(LiveStreamToken::class)->issue($user, $camera);
        $this->actingAsVerified($user);

        $this->authorize("/live/ws?src=entree&token={$token}x")->assertForbidden();
        $this->authorize("/live/ws?src=autre&token={$token}")->assertForbidden();
        $this->authorize("/live/ws?src=entree&token={$token}&exec=1")->assertForbidden();
        $this->authorize("/live/api/streams?src=entree&token={$token}")->assertForbidden();
        $this->authorize('/live/ws?src=exec:sh&token='.$token)->assertForbidden();

        $this->travel(31)->seconds();
        $this->authorize("/live/ws?src=entree&token={$token}")->assertForbidden();
    }

    public function test_switching_to_privacy_revokes_pending_tokens()
    {
        [$camera, $user] = $this->cameraFor(SiteRole::Viewer);
        $token = app(LiveStreamToken::class)->issue($user, $camera);
        $camera->site->forceFill(['mode' => SiteMode::Privacy])->save();

        $this->actingAsVerified($user)->authorize("/live/ws?src=entree&token={$token}")->assertForbidden();
    }

    public function test_a_client_header_cannot_replace_the_nginx_parameter()
    {
        [$camera, $user] = $this->cameraFor(SiteRole::Viewer);
        $token = app(LiveStreamToken::class)->issue($user, $camera);

        $this->actingAsVerified($user)
            ->withHeader('Live-Original-Uri', "/live/ws?src=entree&token={$token}")
            ->get('/internal/live/authorize')
            ->assertForbidden();
    }

    public function test_live_page_lists_cameras_with_their_availability()
    {
        [$camera, $user] = $this->cameraFor(SiteRole::Viewer, SiteMode::Privacy);

        $this->actingAsVerified($user)
            ->get('/live')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('live/index')
                ->where('cameras.0.id', $camera->id)
                ->where('cameras.0.live_allowed', false)
                ->where('cameras.0.blocked_reason', 'Site en mode confidentialité'));
    }
}
