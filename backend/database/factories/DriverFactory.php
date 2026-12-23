<?php

namespace Database\Factories;

use App\Enums\TruckType;
use App\Models\Driver;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Driver>
 */
class DriverFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => null,
            'name' => fake()->name(),
            'phone' => '012 '.fake()->numerify('### ###'),
            'telegram_chat_id' => null,
            'driver_type' => null,
            'active' => true,
        ];
    }

    /** Driver of one truck type: NORMAL (Dry), FREEZER (Frozen) or CHILL (Chill). */
    public function ofType(TruckType $type): static
    {
        return $this->state(fn () => ['driver_type' => $type]);
    }
}
