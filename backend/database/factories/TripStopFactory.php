<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Trip;
use App\Models\TripStop;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TripStop>
 */
class TripStopFactory extends Factory
{
    public function definition(): array
    {
        return [
            'trip_id' => Trip::factory(),
            'stop_sequence' => 1,
            'customer_id' => Customer::factory(),
            'customer_address_id' => CustomerAddress::factory(),
            'status' => 'PENDING',
        ];
    }
}
