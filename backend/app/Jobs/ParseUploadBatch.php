<?php

namespace App\Jobs;

use App\Enums\UploadBatchStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\UploadBatch;
use App\Services\Upload\ExcelParseService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Parses an upload batch file into validated upload_rows. */
class ParseUploadBatch implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 600;

    public function __construct(public int $batchId) {}

    public function handle(ExcelParseService $parser): void
    {
        $batch = UploadBatch::find($this->batchId);
        if ($batch === null) {
            return;
        }

        try {
            $parser->parse($batch);
        } catch (BusinessRuleException $e) {
            // User/data error (e.g. missing column): show it on the batch, do not retry.
            $batch->update([
                'status' => UploadBatchStatus::FAILED,
                'failure_message' => $e->getMessage(),
                'column_matches' => $e->context['columns'] ?? null,
            ]);
        } catch (\Throwable $e) {
            $batch->update([
                'status' => UploadBatchStatus::FAILED,
                'failure_message' => $e->getMessage(),
            ]);
            throw $e;
        }
    }
}
