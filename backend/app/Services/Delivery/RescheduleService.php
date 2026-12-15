<?php

namespace App\Services\Delivery;

use App\Enums\JobStatus;
use App\Enums\Role;
use App\Models\DeliveryJob;
use App\Services\Alerts\AlertService;
use App\Services\Settings\SettingsRepository;
use App\Support\BusinessTime;
use Illuminate\Support\Facades\DB;

/**
 * Step E — failed delivery: the failed job is superseded by the next attempt,
 * automatically SCHEDULED for the next delivery day (same type, attempt_no + 1).
 * Alerts dispatcher + management when the attempt threshold is reached (default 3).
 */
class RescheduleService
{
    public function __construct(
        private readonly ScheduleService $schedule,
        private readonly InvoiceStatusResolver $resolver,
        private readonly SettingsRepository $settings,
        private readonly AlertService $alerts,
    ) {}

    /** @return DeliveryJob|null the new attempt, or null when the job was not FAILED */
    public function rescheduleFailed(DeliveryJob $failed): ?DeliveryJob
    {
        $failed->refresh();
        if ($failed->status !== JobStatus::FAILED) {
            return null;
        }

        return DB::transaction(function () use ($failed) {
            $failed->withStatusNote('Superseded by next delivery attempt.')->save();
            $failed->status = JobStatus::RESCHEDULED;
            $failed->trip_stop_id = null;
            $failed->save();

            $invoice = $failed->invoice()->with('customer')->firstOrFail();
            $base = $failed->scheduled_date
                ? BusinessTime::date($failed->scheduled_date)
                : BusinessTime::today();

            $new = DeliveryJob::create([
                'invoice_id' => $failed->invoice_id,
                'delivery_type' => $failed->delivery_type,
                'total_cartons' => $failed->total_cartons,
                'total_kg' => $failed->total_kg,
                'scheduled_date' => $this->schedule->nextDayAfter($base, $invoice->customer)->toDateString(),
                'status' => JobStatus::SCHEDULED,
                'attempt_no' => $failed->attempt_no + 1,
                'previous_job_id' => $failed->id,
            ]);

            if ($new->attempt_no >= $this->settings->failedAttemptThreshold()) {
                $this->alerts->raise(
                    AlertService::JOB_FAILED_REPEATEDLY,
                    sprintf('Invoice %s (%s) has failed %d times — attempt %d scheduled for %s.',
                        $invoice->invoice_no, $new->delivery_type->value, $failed->attempt_no, $new->attempt_no, $new->scheduled_date),
                    entity: $new,
                    roles: [Role::DISPATCHER, Role::MANAGEMENT],
                );
            }

            $this->resolver->refresh($invoice, 'Failed job rescheduled.');

            return $new;
        });
    }
}
