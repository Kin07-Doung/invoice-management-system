<?php

namespace Tests\Support;

use App\Enums\DeliveryType;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Product;
use App\Models\Zone;

trait MakesIdmsData
{
    protected function makeZone(string $name = 'BKK1', int $routeOrder = 1): Zone
    {
        return Zone::create(['name' => $name, 'route_order' => $routeOrder, 'active' => true]);
    }

    /** @return array{0: Customer, 1: CustomerAddress} */
    protected function makeCustomer(?Zone $zone = null, array $customerAttrs = []): array
    {
        $zone ??= $this->makeZone(uniqueZoneName());
        $customer = Customer::create(array_merge([
            'customer_code' => 'CUST-'.fake()->unique()->numerify('####'),
            'name' => fake()->company(),
            'payment_terms' => 'COD',
            'credit_days' => 0,
            'credit_limit' => 0,
            'delivery_days' => [],
            'active' => true,
        ], $customerAttrs));

        $address = CustomerAddress::create([
            'customer_id' => $customer->id,
            'branch_name' => 'Main',
            'address_code' => 'MAIN',
            'address_text' => '123 Test Street, Phnom Penh',
            'lat' => 11.5465,
            'lng' => 104.9210,
            'zone_id' => $zone->id,
            'receiving_start' => '08:00:00',
            'receiving_end' => '17:00:00',
            'is_default' => true,
        ]);

        return [$customer, $address];
    }

    protected function makeProduct(DeliveryType $type, array $attrs = []): Product
    {
        return Product::create(array_merge([
            'item_code' => 'ITM-'.strtoupper(fake()->unique()->bothify('######')),
            'name' => fake()->words(2, true),
            'delivery_type' => $type,
            'unit' => 'CTN',
            'carton_qty' => 1,
            'weight_kg' => 1,
            'active' => true,
        ], $attrs));
    }

    /**
     * @param  list<array{product: Product, qty: float, amount: float}>  $lines
     */
    protected function makeInvoice(Customer $customer, CustomerAddress $address, array $lines, array $attrs = []): Invoice
    {
        $invoice = Invoice::create(array_merge([
            'invoice_no' => 'INV-'.fake()->unique()->numerify('########'),
            'invoice_date' => now()->toDateString(),
            'customer_id' => $customer->id,
            'customer_address_id' => $address->id,
            'amount' => collect($lines)->sum('amount'),
            'payment_terms' => $customer->payment_terms,
            'status' => 'UPLOADED',
            'imported_at' => now(),
        ], $attrs));

        $lineNo = 1;
        foreach ($lines as $line) {
            $product = $line['product'];
            $cartonQty = (float) $product->carton_qty;
            $cartons = $cartonQty > 0 ? round((float) $line['qty'] / $cartonQty, 3) : (float) $line['qty'];
            InvoiceLine::create([
                'invoice_id' => $invoice->id,
                'line_no' => $lineNo++,
                'product_id' => $product->id,
                'qty' => $line['qty'],
                'unit' => $product->unit,
                'amount' => $line['amount'],
                'delivery_type' => $product->delivery_type,
                'cartons' => $cartons,
                'weight_kg' => round($cartons * (float) $product->weight_kg, 3),
            ]);
        }

        return $invoice->fresh();
    }
}

function uniqueZoneName(): string
{
    return 'ZONE-'.strtoupper(uniqid());
}
