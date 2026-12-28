<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Exports\ReportSummaryExport;
use App\Exports\ReportTableSheet;
use App\Models\DeliveryJob;
use App\Models\Invoice;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Facades\Excel;
use Tests\Support\MakesIdmsData;
use Tests\TestCase;

class ReportExportTest extends TestCase
{
    use MakesIdmsData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_report_downloads_as_excel_with_plain_status_words(): void
    {
        Excel::fake();
        [$customer, $address] = $this->makeCustomer();
        $job = fn (string $date, string $status) => DeliveryJob::factory()->create([
            'invoice_id' => Invoice::factory()->create(['customer_id' => $customer->id, 'customer_address_id' => $address->id])->id,
            'scheduled_date' => $date,
            'status' => $status,
        ]);
        $job('2026-12-20', 'DELIVERED');
        $job('2026-12-20', 'DELIVERED');
        $job('2026-12-21', 'OUT_FOR_DELIVERY');
        $job('2026-11-01', 'DELIVERED');

        $manager = User::factory()->create();
        $manager->assignRole(Role::MANAGEMENT->value);

        $this->actingAs($manager, 'sanctum')
            ->get('/api/v1/reports/summary.xlsx?from=2026-12-01&to=2026-12-31')
            ->assertOk();

        Excel::assertDownloaded('report-2026-12-01-to-2026-12-31.xlsx', function (ReportSummaryExport $export): bool {
            $sheets = collect($export->sheets())->keyBy(fn (ReportTableSheet $sheet) => $sheet->title());
            $summary = $sheets['Summary']->collection()->pluck(1, 0);
            $statuses = $sheets['Jobs by status']->collection()->pluck(1, 0);

            return $summary['Jobs in period'] === 3
                && $summary['Delivered (fully or partly)'] === 2
                && $statuses['Delivered'] === 2
                && $statuses['Out for delivery'] === 1;
        });
    }

    public function test_people_without_report_access_cannot_download_it(): void
    {
        $sales = User::factory()->create();
        $sales->assignRole(Role::SALES->value);

        $this->actingAs($sales, 'sanctum')
            ->get('/api/v1/reports/summary.xlsx')
            ->assertForbidden();
    }
}
