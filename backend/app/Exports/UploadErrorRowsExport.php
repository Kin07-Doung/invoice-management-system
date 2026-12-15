<?php

namespace App\Exports;

use App\Enums\UploadRowStatus;
use App\Models\UploadBatch;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/** Downloads the non-OK rows of an upload batch as .xlsx for fixing and re-upload (brief §7.2). */
class UploadErrorRowsExport implements FromCollection, WithHeadings, WithTitle
{
    public function __construct(private readonly UploadBatch $batch) {}

    public function title(): string
    {
        return 'Upload errors';
    }

    public function headings(): array
    {
        return ['Row', 'Invoice No', 'Status', 'Errors', 'Data (JSON)'];
    }

    public function collection(): Collection
    {
        return $this->batch->rows()
            ->where('status', '!=', UploadRowStatus::OK->value)
            ->orderBy('row_number')
            ->get()
            ->map(fn ($r) => [
                $r->row_number,
                $r->invoice_no,
                $r->status?->value,
                implode(' ', (array) ($r->error_messages ?? [])),
                json_encode($r->mapped_json, JSON_UNESCAPED_UNICODE),
            ]);
    }
}
