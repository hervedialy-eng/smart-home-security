<?php

namespace App\Providers;

use App\Listeners\RecordAuthenticationEvents;
use App\Listeners\RecordSecondFactorProof;
use App\Services\Devices\DeviceGateway;
use App\Services\Devices\FakeGateway;
use App\Services\Devices\HomeAssistantGateway;
use App\Services\Mqtt\BrokerPublisher;
use App\Services\Mqtt\FakePublisher;
use App\Services\Mqtt\Publisher;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(DeviceGateway::class, function (): DeviceGateway {
            return match (config('smarthome.device_gateway')) {
                'home_assistant' => new HomeAssistantGateway(
                    (string) config('smarthome.home_assistant.url'),
                    config('smarthome.home_assistant.token'),
                    (int) config('smarthome.home_assistant.timeout'),
                ),
                default => new FakeGateway,
            };
        });

        $this->app->singleton(Publisher::class, fn (): Publisher => match (config('smarthome.mqtt.publisher')) {
            'broker' => new BrokerPublisher,
            default => new FakePublisher,
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        Event::subscribe(RecordAuthenticationEvents::class);
        Event::subscribe(RecordSecondFactorProof::class);

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)
            ->by($request->user()?->id ?: $request->ip()));

        RateLimiter::for('media', fn (Request $request) => Limit::perMinute(300)
            ->by($request->user()?->id ?: $request->ip()));

        RateLimiter::for('commands', fn (Request $request) => Limit::perMinute(20)
            ->by($request->user()?->id ?: $request->ip()));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
