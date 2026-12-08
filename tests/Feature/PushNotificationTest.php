<?php

namespace Tests\Feature;

use App\Enums\SiteMode;
use App\Enums\SiteRole;
use App\Jobs\SendEventAlert;
use App\Models\AlertDelivery;
use App\Models\Camera;
use App\Models\Event;
use App\Models\Site;
use App\Models\User;
use App\Notifications\IntrusionAlert;
use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PushNotificationTest extends TestCase
{
    use RefreshDatabase;

    // Valeurs factices au bon format (base64url), ne correspondant à aucun navigateur.
    private const string P256DH = 'B-cle-publique-factice-de-test_0123456789';

    private const string AUTH = 'auth-de-test';

    /**
     * @return array<string, mixed>
     */
    private function subscription(string $endpoint = 'https://fcm.googleapis.com/fcm/send/abc123'): array
    {
        return [
            'endpoint' => $endpoint,
            'keys' => ['p256dh' => self::P256DH, 'auth' => self::AUTH],
        ];
    }

    public function test_a_member_subscribes_this_browser_and_keys_are_encrypted_at_rest()
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->actingAsVerified($user)
            ->postJson('/settings/notifications/push', $this->subscription())
            ->assertCreated();

        $this->assertSame(1, $user->pushSubscriptions()->count());
        $raw = DB::table('push_subscriptions')->value('auth_token');
        $this->assertNotSame(self::AUTH, $raw);
        $this->assertSame(self::AUTH, $user->pushSubscriptions()->first()->auth_token);
        $this->assertDatabaseHas('audit_logs', ['action' => 'push.subscribed', 'actor_id' => $user->id]);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function forbiddenEndpoints(): array
    {
        return [
            'adresse interne' => ['https://frigate:5000/api/config'],
            'http en clair' => ['http://fcm.googleapis.com/fcm/send/x'],
            'hôte imitant' => ['https://fcm.googleapis.com.evil.example/x'],
            'port explicite' => ['https://fcm.googleapis.com:8443/x'],
            'ip locale' => ['https://127.0.0.1/x'],
        ];
    }

    #[DataProvider('forbiddenEndpoints')]
    public function test_endpoints_outside_known_push_services_are_refused(string $endpoint)
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->actingAsVerified($user)
            ->postJson('/settings/notifications/push', $this->subscription($endpoint))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('endpoint');
    }

    public function test_apple_and_mozilla_subdomains_are_accepted()
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->actingAsVerified($user)
            ->postJson('/settings/notifications/push', $this->subscription('https://web.push.apple.com/QGuQyavXutnMH'))
            ->assertCreated();
    }

    public function test_unsubscribe_removes_only_this_browser()
    {
        $user = User::factory()->withTwoFactor()->create();
        $user->updatePushSubscription('https://fcm.googleapis.com/fcm/send/a', 'k', 't');
        $user->updatePushSubscription('https://fcm.googleapis.com/fcm/send/b', 'k', 't');

        $this->actingAsVerified($user)
            ->deleteJson('/settings/notifications/push', ['endpoint' => 'https://fcm.googleapis.com/fcm/send/a'])
            ->assertOk();

        $this->assertSame(['https://fcm.googleapis.com/fcm/send/b'], $user->pushSubscriptions()->pluck('endpoint')->all());
    }

    public function test_push_settings_require_a_verified_second_factor()
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->actingAs($user)->postJson('/settings/notifications/push', $this->subscription())->assertUnauthorized();
    }

    public function test_alerts_go_by_push_only_to_members_with_a_subscribed_device()
    {
        Notification::fake();
        config(['smarthome.alerts.channels' => ['database', 'webpush']]);

        $site = Site::factory()->create(['mode' => SiteMode::Away]);
        $camera = Camera::factory()->create(['site_id' => $site->id]);
        $event = Event::factory()->create(['camera_id' => $camera->id]);
        $withPhone = User::factory()->create();
        $withoutPhone = User::factory()->create();
        $site->addMember($withPhone, SiteRole::Admin);
        $site->addMember($withoutPhone, SiteRole::Viewer);
        $withPhone->updatePushSubscription('https://fcm.googleapis.com/fcm/send/a', 'k', 't');

        (new SendEventAlert($event->id))->handle(app(AuditLogger::class));

        Notification::assertSentTo($withPhone, IntrusionAlert::class, fn ($n, array $channels) => $channels === [WebPushChannel::class]);
        $this->assertSame(['database', 'webpush'], AlertDelivery::where('user_id', $withPhone->id)->orderBy('channel')->pluck('channel')->all());
        $this->assertSame(['database'], AlertDelivery::where('user_id', $withoutPhone->id)->pluck('channel')->all());
    }

    public function test_push_payload_has_no_image_and_links_inside_the_app()
    {
        $site = Site::factory()->create(['name' => 'Maison']);
        $camera = Camera::factory()->create(['site_id' => $site->id, 'name' => 'Portail']);
        $event = Event::factory()->create(['camera_id' => $camera->id, 'label' => 'person']);
        $user = User::factory()->create();

        $payload = (new IntrusionAlert($event->load('site', 'camera')))->toWebPush($user, new IntrusionAlert($event))->toArray();

        $this->assertSame('Personne détecté(e) : Portail', $payload['body']);
        $this->assertSame("/events/{$event->id}", $payload['data']['url']);
        $this->assertArrayNotHasKey('image', $payload);
        $this->assertArrayNotHasKey('icon', $payload);
    }

    public function test_notification_settings_page_renders()
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->actingAsVerified($user)
            ->get('/settings/notifications')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('settings/notifications')->where('subscriptionCount', 0));
    }
}
