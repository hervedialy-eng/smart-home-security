<?php

namespace Tests\Feature;

use App\Enums\SiteRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_verified_admin_with_a_site()
    {
        $this->artisan('app:create-admin', ['email' => 'admin@example.com', '--name' => 'Admin', '--site' => 'Domicile'])
            ->expectsQuestion('Mot de passe (12 caractères minimum)', 'Tr3s-S0lide!Pass')
            ->assertSuccessful();

        $user = User::where('email', 'admin@example.com')->firstOrFail();
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame(SiteRole::Admin, $user->roleOn($user->sites()->firstOrFail()));
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.created']);
    }

    public function test_it_rejects_weak_passwords()
    {
        $this->artisan('app:create-admin', ['email' => 'admin@example.com', '--name' => 'Admin', '--site' => 'Domicile'])
            ->expectsQuestion('Mot de passe (12 caractères minimum)', 'faible')
            ->assertFailed();

        $this->assertDatabaseMissing('users', ['email' => 'admin@example.com']);
    }
}
