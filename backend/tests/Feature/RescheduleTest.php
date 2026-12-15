<?php

namespace Tests\Feature;

use App\Enums\DeliveryType;
use App\Enums\JobStatus;
use App\Models\Alert;
use App\Models\DeliveryJob;
use App\Services\Alerts\AlertService;
use App\Services\Delivery\RescheduleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesIdmsData;
use Tests\TestCase;

class RescheduleTest extends TestCase
{
    use MakesIdmsData, RefreshDatabase;

    private function failedJob(int $attempt, string $scheduledDate): DeliveryJob
    {
        [$customer, $address] = $this->makeCustomer($this->makeZone());
        $product = $this->makeProduct(DeliveryType::NORMAL);
        $invoice = $this->makeInvoice($customer, $address, [
            ['product' => $product, 'qty' => 5, 'amount' => 50],
        ]);

        return DeliveryJob::create([
            'invoice_id' => $invoice->id,
            'delivery_type' => DeliveryType::NORMAL,
            'total_cartons' => 5,
            'total_kg' => 10,
            'scheduled_date' => $scheduledDate,
            'status' => JobStatus::FAILED,
            'attempt_no' => $attempt,
        ]);
    }

    public function test_failed_job_reschedules_to_next_working_day(): void
    {
        // 2026-12-18 is a Friday (19 Sat, 20 Sun, 21 Mon).
        $failed = $this->failedJob(1, '2026-12-18');

        $new = app(RescheduleService::class)->rescheduleFailed($failed);

        $this->assertNotNull($new);
        $this->assertSame(JobStatus::SCHEDULED, $new->status);
        $this->assertSame(2, $new->attempt_no);
        $this->assertSame('2026-12-19', $new->scheduled_date->format('Y-m-d'));
        $this->assertSame($failed->id, $new->previous_job_id);
        $this->assertSame(JobStatus::RESCHEDULED, $failed->fresh()->status);
        $this->assertFalse(
            Alert::where('type', AlertService::JOB_FAILED_REPEATEDLY)->exists(),
            'No repeated-failure alert below the threshold (default 3)'
        );
    }

    public function test_third_attempt_raises_alert(): void
    {
        $failed = $this->failedJob(2, '2026-12-19'); // Saturday → next working day Monday 21

        $new = app(RescheduleService::class)->rescheduleFailed($failed);

        $this->assertSame(3, $new->attempt_no);
        $this->assertSame('2026-12-21', $new->scheduled_date->format('Y-m-d'));
        $this->assertTrue(Alert::where('type', AlertService::JOB_FAILED_REPEATEDLY)->exists());
    }

    public function test_non_failed_job_is_not_rescheduled(): void
    {
        $job = $this->failedJob(1, '2026-12-18');
        $job->status = JobStatus::DELIVERED;
        $job->save();

        $this->assertNull(app(RescheduleService::class)->rescheduleFailed($job));
    }
}
