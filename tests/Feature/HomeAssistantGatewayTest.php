<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Services\Devices\HomeAssistantGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HomeAssistantGatewayTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_entity_always_wins_over_parameters()
    {
        Http::fake(['ha.test/*' => Http::response([], 200)]);
        $device = Device::factory()->create(['entity_ref' => 'light.salon']);

        $result = (new HomeAssistantGateway('http://ha.test', 'jeton', 5))
            ->send($device, 'turn_on', ['entity_id' => 'light.voisin', 'brightness_pct' => 50]);

        $this->assertTrue($result->accepted);
        Http::assertSent(fn (Request $request) => $request->url() === 'http://ha.test/api/services/light/turn_on'
            && $request['entity_id'] === 'light.salon'
            && $request['brightness_pct'] === 50
            && $request->hasHeader('Authorization', 'Bearer jeton'));
    }

    public function test_http_errors_are_reported_as_rejections()
    {
        Http::fake(['ha.test/*' => Http::response([], 500)]);
        $device = Device::factory()->create();

        $result = (new HomeAssistantGateway('http://ha.test', 'jeton', 5))->send($device, 'turn_off');

        $this->assertFalse($result->accepted);
        $this->assertSame('home_assistant_http_500', $result->error);
    }
}
