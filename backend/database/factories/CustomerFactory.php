<?php

namespace Database\Factories;

use App\Enums\PaymentTerms;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'customer_code' => 'CUST-'.fake()->unique()->numerify('####'),
            'name' => fake()->company(),
            'phone' => '012 '.fake()->numerify('### ###'),
            'telegram_chat_id' => null,
            'payment_terms' => fake()->randomElement(PaymentTerms::cases()),
            'credit_days' => 30,
            'credit_limit' => 1000,
            'default_receiving_start' => '08:00:00',
            'default_receiving_end' => '17:00:00',
            'delivery_days' => [],
            'active' => true,
        ];
    }

    public function cod(): static
    {
        return $this->state(fn () => ['payment_terms' => PaymentTerms::COD]);
    }

    public function credit(): static
    {
        return $this->state(fn () => ['payment_terms' => PaymentTerms::CREDIT, 'credit_days' => 30, 'credit_limit' => 5000]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['active' => false]);
    }
}
