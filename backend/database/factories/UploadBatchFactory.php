<?php

namespace Database\Factories;

use App\Models\UploadBatch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UploadBatch>
 */
class UploadBatchFactory extends Factory
{
    public function definition(): array
    {
        return [
            'file_name' => 'invoices-'.fake()->date('Ymd-His').'.xlsx',
            'storage_path' => 'uploads/test.xlsx',
            'excel_mapping_id' => null,
            'uploaded_by' => null,
            'total_rows' => 0,
            'ok_rows' => 0,
            'error_rows' => 0,
            'duplicate_rows' => 0,
            'hold_rows' => 0,
            'invoices_created' => 0,
            'status' => 'VALIDATED',
            'progress_pct' => 100,
        ];
    }
}
