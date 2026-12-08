<?php

namespace Tests\Feature;

use App\Enums\SiteRole;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_users_without_second_factor_are_sent_to_security_settings()
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('dashboard'))->assertRedirect(route('security.edit'));
    }

    public function test_authenticated_users_see_only_their_sites()
    {
        $user = User::factory()->withTwoFactor()->create();
        $mine = Site::factory()->create(['name' => 'Mon domicile']);
        $mine->addMember($user, SiteRole::Operator);
        Site::factory()->create(['name' => 'Autre domicile']);

        $this->actingAsVerified($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->has('sites', 1)
                ->where('sites.0.name', 'Mon domicile')
                ->where('sites.0.can_change_mode', true)
                ->has('modes', 5));
    }
}
