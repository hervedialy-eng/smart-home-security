<?php

namespace Tests\Feature\Api;

use App\Enums\SiteMode;
use App\Enums\SiteRole;
use App\Models\Camera;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteApiTest extends TestCase
{
    use RefreshDatabase;

    private function member(Site $site, SiteRole $role): User
    {
        $user = User::factory()->withTwoFactor()->create();
        $site->addMember($user, $role);

        return $user;
    }

    public function test_guests_are_rejected()
    {
        $this->getJson('/api/v1/sites')->assertUnauthorized();
    }

    public function test_users_only_list_their_own_sites()
    {
        $site = Site::factory()->create();
        Site::factory()->count(2)->create();
        $user = $this->member($site, SiteRole::Viewer);

        $this->actingAsVerified($user)
            ->getJson('/api/v1/sites')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $site->id)
            ->assertJsonPath('data.0.role', 'viewer');
    }

    public function test_sites_of_other_households_are_isolated()
    {
        $mine = Site::factory()->create();
        $other = Site::factory()->create();
        Camera::factory()->create(['site_id' => $other->id]);
        $user = $this->member($mine, SiteRole::Admin);

        $this->actingAsVerified($user)->getJson("/api/v1/sites/{$other->id}")->assertForbidden();
        $this->actingAsVerified($user)->getJson("/api/v1/sites/{$other->id}/cameras")->assertForbidden();
        $this->actingAsVerified($user)->putJson("/api/v1/sites/{$other->id}/mode", ['mode' => 'away'])->assertForbidden();
    }

    public function test_camera_listing_never_exposes_stream_details()
    {
        $site = Site::factory()->create();
        Camera::factory()->create(['site_id' => $site->id, 'frigate_name' => 'salon']);
        $user = $this->member($site, SiteRole::Viewer);

        $response = $this->actingAsVerified($user)->getJson("/api/v1/sites/{$site->id}/cameras")->assertOk();

        $this->assertStringNotContainsString('rtsp', strtolower($response->getContent()));
        $this->assertStringNotContainsString('frigate_name', $response->getContent());
    }

    public function test_operator_can_change_mode_and_it_is_audited()
    {
        $site = Site::factory()->create();
        $user = $this->member($site, SiteRole::Operator);

        $this->actingAsVerified($user)
            ->putJson("/api/v1/sites/{$site->id}/mode", ['mode' => 'away'])
            ->assertOk()
            ->assertJsonPath('data.mode', 'away')
            ->assertJsonPath('data.mode_label', 'Absence');

        $this->assertSame(SiteMode::Away, $site->refresh()->mode);
        $this->assertSame($user->id, $site->mode_changed_by);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'site.mode_changed',
            'site_id' => $site->id,
            'actor_id' => $user->id,
        ]);
    }

    public function test_viewers_and_maintenance_cannot_change_mode()
    {
        $site = Site::factory()->create();

        foreach ([SiteRole::Viewer, SiteRole::Maintenance] as $role) {
            $this->actingAsVerified($this->member($site, $role))
                ->putJson("/api/v1/sites/{$site->id}/mode", ['mode' => 'away'])
                ->assertForbidden();
        }

        $this->assertSame(SiteMode::Home, $site->refresh()->mode);
    }

    public function test_unknown_mode_is_rejected()
    {
        $site = Site::factory()->create();

        $this->actingAsVerified($this->member($site, SiteRole::Admin))
            ->putJson("/api/v1/sites/{$site->id}/mode", ['mode' => 'party'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('mode');
    }
}
