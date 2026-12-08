<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;
use Tests\TestCase;

class SecondFactorTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_refuses_users_without_second_factor()
    {
        $this->actingAs(User::factory()->create())
            ->getJson('/api/v1/sites')
            ->assertForbidden()
            ->assertJson(['code' => 'second_factor_required']);
    }

    public function test_api_accepts_sessions_verified_by_a_second_factor()
    {
        $this->actingAsVerified(User::factory()->withTwoFactor()->create())
            ->getJson('/api/v1/sites')
            ->assertOk();
    }

    public function test_password_only_session_is_closed_even_if_a_factor_is_configured()
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->actingAs($user)
            ->getJson('/api/v1/sites')
            ->assertUnauthorized()
            ->assertJson(['code' => 'second_factor_not_verified']);

        $this->assertGuest('web');
    }

    public function test_password_only_web_session_is_sent_back_to_login()
    {
        $this->actingAs(User::factory()->withTwoFactor()->create())
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));

        $this->assertGuest('web');
    }

    public function test_passing_the_totp_challenge_marks_the_session_as_verified()
    {
        $user = User::factory()->withTwoFactor()->create();
        $this->actingAs($user);

        event(new ValidTwoFactorAuthenticationCodeProvided($user));

        $this->getJson('/api/v1/sites')->assertOk();
    }

    public function test_confirming_totp_setup_marks_the_session_as_verified()
    {
        $user = User::factory()->withTwoFactor()->create();
        $this->actingAs($user);

        event(new TwoFactorAuthenticationConfirmed($user));

        $this->get(route('dashboard'))->assertOk();
    }

    public function test_security_settings_remain_reachable_without_second_factor()
    {
        $this->actingAs(User::factory()->create())
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('security.edit'))
            ->assertOk();
    }

    public function test_requirement_can_be_disabled_by_configuration()
    {
        config(['smarthome.require_second_factor' => false]);

        $this->actingAs(User::factory()->create())
            ->getJson('/api/v1/sites')
            ->assertOk();
    }
}
