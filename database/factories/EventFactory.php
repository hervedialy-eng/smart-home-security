<?php

namespace Database\Factories;

use App\Models\Camera;
use App\Models\Event;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Event>
 */
class EventFactory extends Factory
{
    public function definition(): array
    {
        return [
            'camera_id' => Camera::factory(),
            'site_id' => fn (array $attributes) => Camera::query()->whereKey($attributes['camera_id'])->value('site_id'),
            'source_event_id' => fake()->unique()->uuid(),
            'type' => 'alert',
            'label' => 'person',
            'confidence' => 0.82,
            'started_at' => now()->subMinutes(5),
            'ended_at' => now()->subMinutes(4),
        ];
    }
}
