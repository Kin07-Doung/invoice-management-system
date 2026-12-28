<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\JobStatus;
use App\Exports\ReportSummaryExport;
use App\Http\Controllers\Controller;
use App\Models\DeliveryJob;
use App\Models\ProductReturn;
use App\Models\Trip;
use App\Support\BusinessTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Headline KPIs for a date range, on screen (summary) or as an Excel workbook (download).
 */
class ReportController extends Controller
{
    public function summary(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->build($request)]);
    }

    public function download(Request $request): BinaryFileResponse
    {
        $report = $this->build($request);

        return Excel::download(new ReportSummaryExport($report), 'report-'.$report['from'].'-to-'.$report['to'].'.xlsx');
    }

    /**
     * @return array{from: string, to: string, jobs_by_status: Collection<string, int>, on_time_pct: float|null, returns_by_product: Collection<int, array{item_code: string, name: string, qty: float}>, driver_performance: Collection<int, array{driver_id: int|null, driver_name: string|null, trips: int, completed_trips: int}>}
     */
    private function build(Request $request): array
    {
        $to = $request->query('to') ?: BusinessTime::today()->toDateString();
        $from = $request->query('from') ?: BusinessTime::today()->subDays(29)->toDateString();

        $jobRange = DeliveryJob::query()
            ->whereBetween('scheduled_date', [$from, $to])
            ->whereNotIn('status', [JobStatus::RESCHEDULED->value, JobStatus::CANCELLED->value]);

        $statusCounts = (clone $jobRange)
            ->selectRaw('status, COUNT(*) AS c')
            ->groupBy('status')
            ->pluck('c', 'status')
            ->map(fn ($c) => (int) $c);

        $deliveredTotal = ($statusCounts[JobStatus::DELIVERED->value] ?? 0)
            + ($statusCounts[JobStatus::PARTIAL->value] ?? 0);

        $onTime = DeliveryJob::query()
            ->whereBetween('scheduled_date', [$from, $to])
            ->whereIn('status', [JobStatus::DELIVERED->value, JobStatus::PARTIAL->value])
            ->whereHas('stop', fn ($s) => $s->whereDate('completed_at', '=', DB::raw('delivery_jobs.scheduled_date')))
            ->count();

        $returnsByProduct = ProductReturn::query()
            ->whereBetween('returns.created_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->join('products', 'products.id', '=', 'returns.product_id')
            ->selectRaw('products.item_code, products.name, SUM(returns.qty) AS qty')
            ->groupBy('products.item_code', 'products.name')
            ->orderByDesc('qty')
            ->limit(20)
            ->get()
            ->map(fn ($r) => ['item_code' => $r->item_code, 'name' => $r->name, 'qty' => (float) $r->qty]);

        $driverPerformance = Trip::query()
            ->whereBetween('trip_date', [$from, $to])
            ->leftJoin('drivers', 'drivers.id', '=', 'trips.driver_id')
            ->selectRaw('trips.driver_id, drivers.name AS driver_name, COUNT(*) AS trips, SUM(CASE WHEN trips.status IN (\'COMPLETED\',\'CLOSED\') THEN 1 ELSE 0 END) AS completed_trips')
            ->groupBy('trips.driver_id', 'drivers.name')
            ->orderByDesc('trips')
            ->get()
            ->map(fn ($r) => [
                'driver_id' => $r->driver_id,
                'driver_name' => $r->driver_name,
                'trips' => (int) $r->trips,
                'completed_trips' => (int) $r->completed_trips,
            ]);

        return [
            'from' => $from,
            'to' => $to,
            'jobs_by_status' => $statusCounts,
            'on_time_pct' => $deliveredTotal > 0 ? round($onTime / $deliveredTotal * 100, 1) : null,
            'returns_by_product' => $returnsByProduct,
            'driver_performance' => $driverPerformance,
        ];
    }
}
