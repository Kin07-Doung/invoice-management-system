<?php

namespace Database\Factories;

use App\Models\Zone;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Zone>
 */
class ZoneFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => Str::upper(fake()->unique()->bothify('ZONE-##')),
            'route_order' => fake()->numberBetween(1, 20),
            'notes' => fake()->optional()->sentence(),
            'active' => true,
        ];
    }
}
