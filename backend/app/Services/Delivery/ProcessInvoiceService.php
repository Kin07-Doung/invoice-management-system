<?php

namespace App\Services\Delivery;

use App\Models\Invoice;

/**
 * Automatic processing after an invoice is imported (brief §8 A+B):
 * classify & split into F/C/N jobs, then schedule each job.
 */
class ProcessInvoiceService
{
    public function __construct(
        private readonly ClassifyAndSplitService $classifier,
        private readonly ScheduleService $schedule,
        private readonly InvoiceStatusResolver $resolver,
    ) {}

    public function process(Invoice $invoice): void
    {
        $this->classifier->split($invoice);
        $this->schedule->scheduleInvoice($invoice);
        $this->resolver->refresh($invoice);
    }
}
