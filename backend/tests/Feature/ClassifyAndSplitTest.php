<?php

namespace Tests\Feature;

use App\Enums\DeliveryType;
use App\Enums\InvoiceStatus;
use App\Enums\JobStatus;
use App\Services\Delivery\ProcessInvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesIdmsData;
use Tests\TestCase;

class ClassifyAndSplitTest extends TestCase
{
    use MakesIdmsData, RefreshDatabase;

    public function test_invoice_splits_into_one_job_per_type_with_totals(): void
    {
        [$customer, $address] = $this->makeCustomer($this->makeZone());

        $f1 = $this->makeProduct(DeliveryType::FROZEN, ['carton_qty' => 4, 'weight_kg' => 9.5]);
        $f2 = $this->makeProduct(DeliveryType::FROZEN, ['carton_qty' => 12, 'weight_kg' => 8]);
        $c1 = $this->makeProduct(DeliveryType::CHILL, ['carton_qty' => 12, 'weight_kg' => 12]);
        $n1 = $this->makeProduct(DeliveryType::NORMAL, ['carton_qty' => 1, 'weight_kg' => 7.5]);

        $invoice = $this->makeInvoice($customer, $address, [
            ['product' => $f1, 'qty' => 8, 'amount' => 100],
            ['product' => $f2, 'qty' => 24, 'amount' => 200],
            ['product' => $c1, 'qty' => 12, 'amount' => 60],
            ['product' => $n1, 'qty' => 40, 'amount' => 300],
        ]);

        app(ProcessInvoiceService::class)->process($invoice);

        $jobs = $invoice->fresh()->jobs;
        $this->assertCount(3, $jobs);

        $frozen = $jobs->firstWhere('delivery_type', DeliveryType::FROZEN);
        $this->assertNotNull($frozen);
        $this->assertEqualsWithDelta(4.0, (float) $frozen->total_cartons, 0.001); // 8/4 + 24/12
        $this->assertEqualsWithDelta(35.0, (float) $frozen->total_kg, 0.001);    // 2*9.5 + 2*8
        $this->assertSame(JobStatus::SCHEDULED, $frozen->status);
        $this->assertNotEmpty($frozen->scheduled_date);

        $chill = $jobs->firstWhere('delivery_type', DeliveryType::CHILL);
        $this->assertEqualsWithDelta(1.0, (float) $chill->total_cartons, 0.001);

        $normal = $jobs->firstWhere('delivery_type', DeliveryType::NORMAL);
        $this->assertEqualsWithDelta(40.0, (float) $normal->total_cartons, 0.001);
        $this->assertEqualsWithDelta(300.0, (float) $normal->total_kg, 0.001);

        $this->assertSame(InvoiceStatus::SCHEDULED, $invoice->fresh()->status);
    }

    public function test_processing_is_idempotent(): void
    {
        [$customer, $address] = $this->makeCustomer($this->makeZone());
        $product = $this->makeProduct(DeliveryType::NORMAL);

        $invoice = $this->makeInvoice($customer, $address, [
            ['product' => $product, 'qty' => 5, 'amount' => 25],
        ]);

        $service = app(ProcessInvoiceService::class);
        $service->process($invoice);
        $service->process($invoice->fresh());

        $this->assertSame(1, $invoice->fresh()->jobs()->count());
    }
}
