<?php

namespace Database\Factories;

use App\Enums\DeliveryType;
use App\Models\Driver;
use App\Models\Trip;
use App\Models\Truck;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Trip>
 */
class TripFactory extends Factory
{
    public function definition(): array
    {
        return [
            'trip_no' => 'TRP-'.fake()->unique()->bothify('##########'),
            'trip_date' => now()->toDateString(),
            'delivery_type' => fake()->randomElement(DeliveryType::cases()),
            'truck_id' => Truck::factory(),
            'driver_id' => Driver::factory(),
            'status' => 'PLANNED',
            'planned_cartons' => 0,
            'planned_kg' => 0,
        ];
    }
}
