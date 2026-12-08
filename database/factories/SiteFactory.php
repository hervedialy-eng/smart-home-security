<?php

namespace Database\Factories;

use App\Models\Site;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Site>
 */
class SiteFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Domicile '.fake()->city(),
            'timezone' => 'Africa/Abidjan',
        ];
    }
}
