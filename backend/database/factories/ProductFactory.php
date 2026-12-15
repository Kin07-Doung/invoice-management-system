<?php

namespace Database\Factories;

use App\Enums\DeliveryType;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'item_code' => 'ITM-'.strtoupper(fake()->unique()->bothify('######')),
            'name' => fake()->words(3, true),
            'delivery_type' => fake()->randomElement(DeliveryType::cases()),
            'unit' => 'PCS',
            'carton_qty' => fake()->numberBetween(1, 24),
            'weight_kg' => fake()->randomFloat(3, 0.1, 25),
            'volume_carton_equiv' => fake()->randomFloat(3, 0.1, 2),
            'active' => true,
        ];
    }

    public function frozen(): static
    {
        return $this->state(fn () => ['delivery_type' => DeliveryType::FROZEN]);
    }

    public function chill(): static
    {
        return $this->state(fn () => ['delivery_type' => DeliveryType::CHILL]);
    }

    public function normal(): static
    {
        return $this->state(fn () => ['delivery_type' => DeliveryType::NORMAL]);
    }

    public function withoutType(): static
    {
        return $this->state(fn () => ['delivery_type' => null]);
    }
}
