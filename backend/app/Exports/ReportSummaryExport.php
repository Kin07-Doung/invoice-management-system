<?php

namespace App\Exports;

use App\Enums\JobStatus;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** The Reports page as an Excel workbook: summary, jobs by status, returned products and drivers. */
class ReportSummaryExport implements Export, WithMultipleSheets
{
    /**
     * @param  array{from: string, to: string, jobs_by_status: Collection<string, int>, on_time_pct: float|null, returns_by_product: Collection<int, array{item_code: string, name: string, qty: float}>, driver_performance: Collection<int, array{driver_id: int|null, driver_name: string|null, trips: int, completed_trips: int}>}  $report
     */
    public function __construct(private readonly array $report) {}

    public function sheets(): array
    {
        $statusCounts = $this->report['jobs_by_status'];
        $totalJobs = $statusCounts->sum();
        $delivered = ($statusCounts[JobStatus::DELIVERED->value] ?? 0) + ($statusCounts[JobStatus::PARTIAL->value] ?? 0);

        return [
            new ReportTableSheet('Summary', ['What', 'Number'], [
                ['From', $this->report['from']],
                ['To', $this->report['to']],
                ['Jobs in period', $totalJobs],
                ['Delivered (fully or partly)', $delivered],
                ['On time (%)', $this->report['on_time_pct'] ?? '—'],
                ['Failed jobs', $statusCounts[JobStatus::FAILED->value] ?? 0],
            ]),
            new ReportTableSheet('Jobs by status', ['Status', 'Jobs'], $statusCounts
                ->map(fn (int $count, string $status) => [JobStatus::tryFrom($status)?->label() ?? $status, $count])
                ->values()
                ->all()),
            new ReportTableSheet('Returned products', ['Product', 'Item code', 'Qty returned'], $this->report['returns_by_product']
                ->map(fn (array $row) => [$row['name'], $row['item_code'], $row['qty']])
                ->all()),
            new ReportTableSheet('Drivers', ['Driver', 'Trips', 'Completed'], $this->report['driver_performance']
                ->map(fn (array $row) => [$row['driver_name'] ?? 'Unassigned', $row['trips'], $row['completed_trips']])
                ->all()),
        ];
    }
}
