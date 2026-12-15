<?php

namespace App\Jobs;

use App\Models\Invoice;
use App\Services\Delivery\ProcessInvoiceService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/** Automatic processing of one imported invoice: classify & split, then schedule. */
class ProcessInvoiceJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $invoiceId) {}

    public function handle(ProcessInvoiceService $processor): void
    {
        $invoice = Invoice::find($this->invoiceId);
        if ($invoice === null) {
            return;
        }

        DB::transaction(fn () => $processor->process($invoice));
    }
}
