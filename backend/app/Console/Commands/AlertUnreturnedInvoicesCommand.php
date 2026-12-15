<?php

namespace App\Console\Commands;

use App\Enums\InvoiceStatus;
use App\Enums\Role;
use App\Models\Alert;
use App\Models\Invoice;
use App\Services\Alerts\AlertService;
use App\Services\Settings\SettingsRepository;
use App\Support\BusinessTime;
use Illuminate\Console\Command;

/**
 * End-of-day check (brief §10): delivered invoices whose signed copy has not been
 * returned by the configured alert time (default 18:00 Phnom Penh) raise an alert
 * to the driver, dispatcher and accounting — once per invoice per day.
 */
class AlertUnreturnedInvoicesCommand extends Command
{
    protected $signature = 'idms:alert-unreturned';

    protected $description = 'Alert when delivered invoice copies have not been returned by the alert time';

    public function handle(SettingsRepository $settings, AlertService $alerts): int
    {
        $now = BusinessTime::now();
        [$h, $m] = array_map('intval', explode(':', $settings->invoiceReturnAlertTime()) + [0, 0]);
        if ($now->lessThan($now->setTime($h, $m))) {
            $this->info('Before invoice-return alert time — nothing to do.');

            return self::SUCCESS;
        }

        $today = BusinessTime::today()->toDateString();
        $raised = 0;

        $invoices = Invoice::query()
            ->whereIn('status', [InvoiceStatus::DELIVERED->value, InvoiceStatus::PARTIAL->value])
            ->whereNotNull('delivery_date')
            ->whereDate('delivery_date', '<=', $today)
            ->whereDoesntHave('invoiceReturn')
            ->with(['customer', 'jobs.stop.trip.driver'])
            ->get();

        foreach ($invoices as $invoice) {
            $alreadyAlerted = Alert::query()
                ->where('type', AlertService::INVOICE_NOT_RETURNED)
                ->where('entity_type', 'Invoice')
                ->where('entity_id', $invoice->id)
                ->whereDate('sent_at', $today)
                ->exists();
            if ($alreadyAlerted) {
                continue;
            }

            $driverUserIds = $invoice->jobs
                ->map(fn ($job) => $job->stop?->trip?->driver?->user_id)
                ->filter()
                ->unique()
                ->values()
                ->all();

            $alerts->raise(
                AlertService::INVOICE_NOT_RETURNED,
                sprintf('Signed copy of invoice %s (%s, delivery %s) has not been returned.',
                    $invoice->invoice_no, $invoice->customer?->name ?? '—', $invoice->delivery_date),
                entity: $invoice,
                roles: [Role::DISPATCHER, Role::ACCOUNTING],
                userIds: array_map('intval', $driverUserIds),
            );
            $raised++;
        }

        $this->info("Raised {$raised} unreturned-invoice alert(s).");

        return self::SUCCESS;
    }
}
