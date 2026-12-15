<?php

namespace App\Services\Delivery;

use App\Enums\DeliveryType;
use App\Enums\JobStatus;
use App\Models\Customer;
use App\Models\Invoice;
use App\Services\Settings\SettingsRepository;
use App\Support\BusinessTime;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Step B — schedule: compute each job's scheduled_date.
 *
 *  - Imported before the cut-off for its type (default 15:00, Phnom Penh) → next delivery day.
 *  - Imported at/after cut-off → the delivery day after that.
 *  - Delivery days skip non-working weekdays (default Sunday), holidays, and days outside the
 *    customer's delivery_days (when set).
 */
class ScheduleService
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly WorkingCalendar $calendar,
    ) {}

    public function computeDate(DeliveryType $type, DateTimeInterface $importedAt, ?Customer $customer = null): CarbonImmutable
    {
        $local = BusinessTime::local($importedAt);
        [$h, $m] = array_map('intval', explode(':', $this->settings->cutoffTime($type)) + [0, 0]);
        $cutoff = $local->setTime($h, $m);
        $days = $customer?->allowedWeekdays() ?? [];

        $date = $this->calendar->nextDeliveryDay($local->startOfDay(), $days);
        if ($local->greaterThanOrEqualTo($cutoff)) {
            $date = $this->calendar->nextDeliveryDay($date, $days);
        }

        return $date;
    }

    /** Next delivery day after $after for a rescheduled job (Step E). */
    public function nextDayAfter(CarbonImmutable $after, ?Customer $customer = null): CarbonImmutable
    {
        return $this->calendar->nextDeliveryDay($after, $customer?->allowedWeekdays() ?? []);
    }

    /** Schedule all PENDING jobs of an invoice; updates the invoice's delivery_date. */
    public function scheduleInvoice(Invoice $invoice): void
    {
        $invoice->loadMissing('customer', 'jobs');
        foreach ($invoice->jobs as $job) {
            if ($job->status !== JobStatus::PENDING) {
                continue;
            }
            $job->scheduled_date = $this->computeDate($job->delivery_type, $invoice->imported_at, $invoice->customer)->toDateString();
            $job->status = JobStatus::SCHEDULED;
            $job->save();
        }
        // delivery_date = latest scheduled date among current jobs (when the whole invoice is expected to be delivered)
        $invoice->delivery_date = $invoice->jobs()->whereNotIn('status', [JobStatus::RESCHEDULED->value, JobStatus::CANCELLED->value])->max('scheduled_date');
        $invoice->save();
    }
}
