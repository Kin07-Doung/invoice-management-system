<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Invoice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'invoice_no' => 'INV-'.fake()->unique()->numerify('########'),
            'invoice_date' => now()->toDateString(),
            'customer_id' => Customer::factory(),
            'customer_address_id' => null,
            'amount' => fake()->randomFloat(2, 10, 5000),
            'payment_terms' => 'COD',
            'batch_id' => null,
            'status' => 'UPLOADED',
            'delivery_date' => null,
            'due_date' => now()->toDateString(),
            'remarks' => null,
            'imported_at' => now(),
        ];
    }
}
