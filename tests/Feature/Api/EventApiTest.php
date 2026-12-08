<?php

namespace Tests\Feature\Api;

use App\Enums\SiteRole;
use App\Models\Camera;
use App\Models\Event;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_members_list_only_events_of_their_sites_newest_first()
    {
        $site = Site::factory()->create();
        $camera = Camera::factory()->create(['site_id' => $site->id]);
        $old = Event::factory()->create(['camera_id' => $camera->id, 'started_at' => now()->subHour()]);
        $new = Event::factory()->create(['camera_id' => $camera->id, 'started_at' => now()->subMinute()]);
        Event::factory()->create(); // autre site

        $user = User::factory()->withTwoFactor()->create();
        $site->addMember($user, SiteRole::Viewer);

        $this->actingAsVerified($user)
            ->getJson('/api/v1/events')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $new->id)
            ->assertJsonPath('data.1.id', $old->id)
            ->assertJsonPath('data.0.camera.name', $camera->name);
    }

    public function test_events_are_cursor_paginated()
    {
        $site = Site::factory()->create();
        $camera = Camera::factory()->create(['site_id' => $site->id]);
        Event::factory()->count(12)->create(['camera_id' => $camera->id]);
        $user = User::factory()->withTwoFactor()->create();
        $site->addMember($user, SiteRole::Admin);

        $this->actingAsVerified($user)
            ->getJson('/api/v1/events?per_page=10')
            ->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonStructure(['meta' => ['next_cursor']]);
    }

    public function test_maintenance_profile_cannot_see_events_or_media()
    {
        $site = Site::factory()->create();
        $camera = Camera::factory()->create(['site_id' => $site->id]);
        $event = Event::factory()->create(['camera_id' => $camera->id]);
        $user = User::factory()->withTwoFactor()->create();
        $site->addMember($user, SiteRole::Maintenance);

        $this->actingAsVerified($user)->getJson('/api/v1/events')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAsVerified($user)->getJson("/api/v1/events/{$event->id}")->assertForbidden();
    }

    public function test_event_of_another_site_is_forbidden()
    {
        $event = Event::factory()->create();
        $site = Site::factory()->create();
        $user = User::factory()->withTwoFactor()->create();
        $site->addMember($user, SiteRole::Admin);

        $this->actingAsVerified($user)->getJson("/api/v1/events/{$event->id}")->assertForbidden();
    }
}
