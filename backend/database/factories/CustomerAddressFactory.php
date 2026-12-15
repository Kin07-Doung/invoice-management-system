<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerAddress>
 */
class CustomerAddressFactory extends Factory
{
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'branch_name' => 'Main branch',
            'address_code' => 'MAIN',
            'address_text' => fake()->address(),
            'lat' => fake()->latitude(11.50, 11.62),
            'lng' => fake()->longitude(104.84, 104.99),
            'zone_id' => Zone::factory(),
            'receiving_start' => '08:00:00',
            'receiving_end' => '17:00:00',
            'is_default' => true,
        ];
    }

    public function withoutZone(): static
    {
        return $this->state(fn () => ['zone_id' => null]);
    }
}
