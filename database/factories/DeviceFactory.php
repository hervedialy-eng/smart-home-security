<?php

namespace Database\Factories;

use App\Enums\DeviceKind;
use App\Models\Device;
use App\Models\Site;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Device>
 */
class DeviceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'site_id' => Site::factory(),
            'kind' => DeviceKind::Light,
            'name' => 'Lumière salon',
            'entity_ref' => 'light.salon_'.fake()->unique()->numberBetween(1, 99999),
            'reports_state' => true,
        ];
    }

    public function siren(): static
    {
        return $this->state(fn () => [
            'kind' => DeviceKind::Siren,
            'name' => 'Sirène',
            'entity_ref' => 'siren.salon_'.fake()->unique()->numberBetween(1, 99999),
        ]);
    }

    public function withoutStateFeedback(): static
    {
        return $this->state(fn () => [
            'kind' => DeviceKind::Tv,
            'name' => 'Télévision (IR)',
            'entity_ref' => 'remote.tv_'.fake()->unique()->numberBetween(1, 99999),
            'reports_state' => false,
        ]);
    }
}
