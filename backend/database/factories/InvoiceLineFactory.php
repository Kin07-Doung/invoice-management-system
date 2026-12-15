<?php

namespace Database\Factories;

use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InvoiceLine>
 */
class InvoiceLineFactory extends Factory
{
    public function definition(): array
    {
        return [
            'invoice_id' => Invoice::factory(),
            'line_no' => 1,
            'product_id' => Product::factory(),
            'qty' => fake()->numberBetween(1, 100),
            'unit' => 'PCS',
            'amount' => fake()->randomFloat(2, 1, 1000),
            'delivery_type' => 'N',
            'cartons' => 1,
            'weight_kg' => 1,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function ($line) {
            if ($line->product instanceof Product && $line->product->delivery_type !== null) {
                $line->delivery_type = $line->product->delivery_type;
                $cartonQty = (float) $line->product->carton_qty;
                $line->cartons = $cartonQty > 0 ? round((float) $line->qty / $cartonQty, 3) : (float) $line->qty;
                $line->weight_kg = round($line->cartons * (float) $line->product->weight_kg, 3);
            }
        });
    }
}
