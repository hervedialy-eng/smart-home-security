<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_api_accepts_users_with_totp()
    {
        $this->actingAs(User::factory()->withTwoFactor()->create())
            ->getJson('/api/v1/sites')
            ->assertOk();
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
