<?php

namespace Tests\Feature;

use App\Models\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AddCameraCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_adds_a_camera_by_site_name()
    {
        $site = Site::create(['name' => 'Domicile']);

        $this->artisan('app:add-camera', ['site' => 'Domicile', 'frigate_name' => 'salon', '--name' => 'Salon'])
            ->assertSuccessful();

        $this->assertDatabaseHas('cameras', ['site_id' => $site->id, 'frigate_name' => 'salon', 'name' => 'Salon']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'camera.created']);
    }

    public function test_it_refuses_urls_and_duplicates()
    {
        $site = Site::create(['name' => 'Domicile']);

        $this->artisan('app:add-camera', ['site' => (string) $site->id, 'frigate_name' => 'rtsp://user:pass@10.0.0.2/stream1'])
            ->assertFailed();
        $this->assertDatabaseCount('cameras', 0);

        $this->artisan('app:add-camera', ['site' => (string) $site->id, 'frigate_name' => 'salon'])->assertSuccessful();
        $this->artisan('app:add-camera', ['site' => (string) $site->id, 'frigate_name' => 'salon'])->assertFailed();
        $this->assertDatabaseCount('cameras', 1);
    }

    public function test_it_refuses_a_frigate_name_used_on_another_site()
    {
        Site::create(['name' => 'Domicile']);
        Site::create(['name' => 'Bureau']);

        $this->artisan('app:add-camera', ['site' => 'Domicile', 'frigate_name' => 'salon'])->assertSuccessful();
        $this->artisan('app:add-camera', ['site' => 'Bureau', 'frigate_name' => 'salon'])->assertFailed();
        $this->assertDatabaseCount('cameras', 1);
    }

    public function test_it_fails_for_an_unknown_site()
    {
        $this->artisan('app:add-camera', ['site' => 'Inconnu', 'frigate_name' => 'salon'])->assertFailed();
    }
}
