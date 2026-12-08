<?php

namespace Database\Factories;

use App\Models\Camera;
use App\Models\Site;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Camera>
 */
class CameraFactory extends Factory
{
    public function definition(): array
    {
        return [
            'site_id' => Site::factory(),
            'name' => 'Salon',
            'model' => 'Tapo C210',
            'frigate_name' => 'salon_'.fake()->unique()->numberBetween(1, 99999),
        ];
    }
}
