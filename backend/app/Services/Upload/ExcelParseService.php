<?php

namespace App\Services\Upload;

use App\Enums\Role;
use App\Enums\UploadBatchStatus;
use App\Enums\UploadRowStatus;
use App\Exceptions\BusinessRuleException;
use App\Imports\InvoiceRowsImport;
use App\Models\ExcelMapping;
use App\Models\UploadBatch;
use App\Models\UploadRow;
use App\Services\Alerts\AlertService;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Parses an uploaded .xlsx into upload_rows (brief §7.2 steps 2–4) and raises upload alerts.
 * Idempotent: existing rows of the batch are deleted first, so a retried job never duplicates.
 */
class ExcelParseService
{
    public function __construct(private readonly AlertService $alerts) {}

    public function parse(UploadBatch $batch): void
    {
        $mapping = $batch->mapping ?? ExcelMapping::defaultTemplate();
        if ($mapping === null) {
            throw new BusinessRuleException(
                'No Excel column mapping configured. Create one in Settings → Excel Mapping.',
                'NO_MAPPING',
            );
        }

        $batch->rows()->delete();
        $batch->update([
            'excel_mapping_id' => $batch->excel_mapping_id ?: $mapping->id,
            'status' => UploadBatchStatus::PARSING,
            'progress_pct' => 0,
            'failure_message' => null,
            'column_matches' => null,
        ]);

        $validator = app(RowValidationService::class)
            ->setDateFormat($mapping->date_format)
            ->setLayout($mapping->layout);

        $import = new InvoiceRowsImport($batch, $mapping, $validator);
        $path = Storage::disk('local')->path($batch->storage_path);
        Excel::import(
            $import,
            $path,
            null,
            $mapping->sheet_name ?: null,
        );
        $import->assertHeaderFound();

        $batch->update(['column_matches' => $import->columnMatches()]);
        $this->finalize($batch->refresh());
    }

    /** Recompute batch counters from upload_rows and raise alerts for ERROR/HOLD rows. */
    private function finalize(UploadBatch $batch): void
    {
        $counts = UploadRow::query()
            ->where('batch_id', $batch->id)
            ->selectRaw('status, COUNT(*) AS c')
            ->groupBy('status')
            ->pluck('c', 'status');

        $batch->update([
            'total_rows' => (int) $counts->sum(),
            'ok_rows' => (int) ($counts[UploadRowStatus::OK->value] ?? 0),
            'error_rows' => (int) ($counts[UploadRowStatus::ERROR->value] ?? 0),
            'duplicate_rows' => (int) ($counts[UploadRowStatus::DUPLICATE->value] ?? 0),
            'hold_rows' => (int) ($counts[UploadRowStatus::HOLD->value] ?? 0),
            'status' => UploadBatchStatus::VALIDATED,
            'progress_pct' => 100,
        ]);

        if ($batch->error_rows > 0 || $batch->hold_rows > 0) {
            $this->alerts->raise(
                AlertService::UPLOAD_ISSUES,
                sprintf('Upload "%s" finished with %d error row(s) and %d on hold — please review.',
                    $batch->file_name, $batch->error_rows, $batch->hold_rows),
                entity: $batch,
                userIds: $batch->uploaded_by ? [(int) $batch->uploaded_by] : [],
            );
        }

        if ($batch->hold_rows > 0) {
            $codes = UploadRow::query()
                ->where('batch_id', $batch->id)
                ->where('status', UploadRowStatus::HOLD->value)
                ->pluck('mapped_json')
                ->map(fn ($j) => data_get(json_decode((string) $j, true), 'customer_code'))
                ->filter()
                ->unique()
                ->take(10)
                ->implode(', ');

            $this->alerts->raise(
                AlertService::CUSTOMER_MISSING_ZONE,
                sprintf('Customer(s) missing zone/address need fixing before delivery can be planned: %s', $codes),
                entity: $batch,
                roles: [Role::SALES],
            );
        }
    }
}
