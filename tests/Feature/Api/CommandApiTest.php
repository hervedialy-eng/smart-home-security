<?php

namespace Tests\Feature\Api;

use App\Enums\CommandStatus;
use App\Enums\SiteRole;
use App\Jobs\ExecuteDeviceCommand;
use App\Jobs\StopSiren;
use App\Models\Command;
use App\Models\Device;
use App\Models\Site;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Devices\DeviceGateway;
use App\Services\Devices\FakeGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class CommandApiTest extends TestCase
{
    use RefreshDatabase;

    private Site $site;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->site = Site::factory()->create();
        $this->operator = User::factory()->withTwoFactor()->create();
        $this->site->addMember($this->operator, SiteRole::Operator);
    }

    private function gateway(): FakeGateway
    {
        /** @var FakeGateway $gateway */
        $gateway = app(DeviceGateway::class);

        return $gateway;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function send(Device $device, array $payload, ?User $user = null, ?string $key = null)
    {
        return $this->actingAsVerified($user ?? $this->operator)
            ->withHeader('Idempotency-Key', $key ?? Str::random(20))
            ->postJson("/api/v1/devices/{$device->id}/commands", $payload);
    }

    public function test_light_command_is_accepted_then_confirmed_by_real_state()
    {
        $light = Device::factory()->create(['site_id' => $this->site->id]);

        $response = $this->send($light, ['action' => 'turn_on', 'parameters' => ['brightness_pct' => 100]]);

        $response->assertAccepted()->assertJsonPath('data.action', 'turn_on');

        $command = Command::firstOrFail();
        $this->assertSame(CommandStatus::Executed, $command->status);
        $this->assertNotNull($command->sent_at);
        $this->assertNotNull($command->executed_at);
        $this->assertSame('on', $command->result['observed_state']);
        $this->assertSame(['brightness_pct' => 100], $this->gateway()->sent[0]['parameters']);
    }

    public function test_device_without_state_feedback_stays_sent_not_executed()
    {
        $tv = Device::factory()->withoutStateFeedback()->create(['site_id' => $this->site->id]);

        $this->send($tv, ['action' => 'turn_on'])->assertAccepted();

        $command = Command::firstOrFail();
        $this->assertSame(CommandStatus::Sent, $command->status);
        $this->assertNull($command->executed_at);
        $this->assertSame('État non confirmé', $command->result['note']);
    }

    public function test_command_stays_sent_when_observed_state_does_not_match()
    {
        $light = Device::factory()->create(['site_id' => $this->site->id]);
        $this->gateway()->ignoreCommands = true;

        $this->send($light, ['action' => 'turn_on'])->assertAccepted();

        $this->assertSame(CommandStatus::Sent, Command::firstOrFail()->status);
    }

    public function test_rejected_command_is_marked_failed()
    {
        $light = Device::factory()->create(['site_id' => $this->site->id]);
        $this->gateway()->reject = true;

        $this->send($light, ['action' => 'turn_on'])->assertAccepted();

        $command = Command::firstOrFail();
        $this->assertSame(CommandStatus::Failed, $command->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'command.failed']);
    }

    public function test_expired_command_is_never_sent()
    {
        Queue::fake();
        $light = Device::factory()->create(['site_id' => $this->site->id]);

        $this->send($light, ['action' => 'turn_on'])->assertAccepted();
        $command = Command::firstOrFail();

        $this->travel(5)->minutes();
        (new ExecuteDeviceCommand($command->id))->handle($this->gateway(), app(AuditLogger::class));

        $this->assertSame(CommandStatus::Expired, $command->refresh()->status);
        $this->assertSame([], $this->gateway()->sent);
    }

    public function test_same_idempotency_key_returns_the_existing_command()
    {
        $light = Device::factory()->create(['site_id' => $this->site->id]);

        $first = $this->send($light, ['action' => 'turn_on'], key: 'retry-key-0001')->assertAccepted();
        $second = $this->send($light, ['action' => 'turn_on'], key: 'retry-key-0001')->assertOk();

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(1, Command::count());
        $this->assertCount(1, $this->gateway()->sent);
    }

    public function test_idempotency_key_is_required()
    {
        $light = Device::factory()->create(['site_id' => $this->site->id]);

        $this->actingAsVerified($this->operator)
            ->postJson("/api/v1/devices/{$light->id}/commands", ['action' => 'turn_on'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('idempotency_key');
    }

    public function test_actions_outside_the_whitelist_are_rejected()
    {
        $light = Device::factory()->create(['site_id' => $this->site->id]);

        $this->send($light, ['action' => 'unlock'])->assertUnprocessable()->assertJsonValidationErrors('action');
        $this->assertSame(0, Command::count());
    }

    public function test_siren_requires_explicit_human_confirmation()
    {
        $siren = Device::factory()->siren()->create(['site_id' => $this->site->id]);

        $this->send($siren, ['action' => 'turn_on', 'parameters' => ['duration' => 30]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('confirm');

        $this->assertSame(0, Command::count());
    }

    public function test_siren_duration_is_bounded()
    {
        $siren = Device::factory()->siren()->create(['site_id' => $this->site->id]);

        $this->send($siren, ['action' => 'turn_on', 'confirm' => true, 'parameters' => ['duration' => 3600]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('parameters.duration');
    }

    public function test_confirmed_siren_is_stopped_automatically_after_its_duration()
    {
        Queue::fake([StopSiren::class]);
        $siren = Device::factory()->siren()->create(['site_id' => $this->site->id]);

        $this->send($siren, ['action' => 'turn_on', 'confirm' => true, 'parameters' => ['duration' => 30]])
            ->assertAccepted();

        $command = Command::firstOrFail();
        $this->assertNotNull($command->confirmed_at);
        Queue::assertPushed(StopSiren::class, fn (StopSiren $job) => $job->deviceId === $siren->id);
    }

    public function test_siren_can_always_be_stopped_without_confirmation()
    {
        $siren = Device::factory()->siren()->create(['site_id' => $this->site->id]);

        $this->send($siren, ['action' => 'turn_off'])->assertAccepted();

        $this->assertSame(CommandStatus::Executed, Command::firstOrFail()->status);
    }

    public function test_viewers_cannot_send_commands()
    {
        $light = Device::factory()->create(['site_id' => $this->site->id]);
        $viewer = User::factory()->withTwoFactor()->create();
        $this->site->addMember($viewer, SiteRole::Viewer);

        $this->send($light, ['action' => 'turn_on'], $viewer)->assertForbidden();
    }

    public function test_devices_of_other_sites_cannot_be_commanded_or_read()
    {
        $foreign = Device::factory()->create();

        $this->send($foreign, ['action' => 'turn_on'])->assertForbidden();

        $this->send(Device::factory()->create(['site_id' => $this->site->id]), ['action' => 'turn_on']);
        $command = Command::firstOrFail();
        $stranger = User::factory()->withTwoFactor()->create();

        $this->actingAsVerified($stranger)->getJson("/api/v1/commands/{$command->public_id}")->assertForbidden();
        $this->actingAsVerified($this->operator)->getJson("/api/v1/commands/{$command->public_id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'executed');
    }

    public function test_targeting_parameters_cannot_redirect_a_command_to_another_entity()
    {
        $light = Device::factory()->create(['site_id' => $this->site->id]);

        foreach (['entity_id', 'area_id', 'device_id'] as $key) {
            $this->send($light, ['action' => 'turn_on', 'parameters' => [$key => 'light.voisin']])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('parameters');
        }

        $this->assertSame(0, Command::count());
    }

    public function test_parameter_values_are_validated()
    {
        $light = Device::factory()->create(['site_id' => $this->site->id]);

        $this->send($light, ['action' => 'turn_on', 'parameters' => ['brightness_pct' => 250]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('parameters.brightness_pct');
    }
}
