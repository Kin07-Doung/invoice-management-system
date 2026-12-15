<?php

namespace Database\Factories;

use App\Enums\DeliveryType;
use App\Models\DeliveryJob;
use App\Models\Invoice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeliveryJob>
 */
class DeliveryJobFactory extends Factory
{
    public function definition(): array
    {
        return [
            'invoice_id' => Invoice::factory(),
            'delivery_type' => fake()->randomElement(DeliveryType::cases()),
            'total_cartons' => fake()->randomFloat(3, 0.5, 100),
            'total_kg' => fake()->randomFloat(3, 1, 500),
            'scheduled_date' => now()->addDay()->toDateString(),
            'status' => 'SCHEDULED',
            'trip_stop_id' => null,
            'attempt_no' => 1,
        ];
    }
}
