<?php

namespace Database\Factories;

use App\Enums\TruckType;
use App\Models\Truck;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Truck>
 */
class TruckFactory extends Factory
{
    public function definition(): array
    {
        return [
            'plate_no' => fake()->unique()->bothify('2?-####'),
            'truck_type' => fake()->randomElement(TruckType::cases()),
            'capacity_cartons' => fake()->numberBetween(300, 1500),
            'capacity_kg' => fake()->numberBetween(1500, 9000),
            'max_stops' => 20,
            'default_driver_id' => null,
            'active' => true,
        ];
    }

    public function freezer(float $cartons = 500, float $kg = 3000): static
    {
        return $this->state(fn () => [
            'truck_type' => TruckType::FREEZER,
            'capacity_cartons' => $cartons,
            'capacity_kg' => $kg,
        ]);
    }

    public function chill(float $cartons = 800, float $kg = 6000): static
    {
        return $this->state(fn () => [
            'truck_type' => TruckType::CHILL,
            'capacity_cartons' => $cartons,
            'capacity_kg' => $kg,
        ]);
    }

    public function normal(float $cartons = 1200, float $kg = 8000): static
    {
        return $this->state(fn () => [
            'truck_type' => TruckType::NORMAL,
            'capacity_cartons' => $cartons,
            'capacity_kg' => $kg,
        ]);
    }
}
