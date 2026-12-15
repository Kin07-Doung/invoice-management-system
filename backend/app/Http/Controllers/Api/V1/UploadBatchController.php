<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UploadBatchStatus;
use App\Exceptions\BusinessRuleException;
use App\Exports\UploadErrorRowsExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UploadInvoiceFileRequest;
use App\Http\Resources\UploadBatchResource;
use App\Http\Resources\UploadRowResource;
use App\Jobs\ParseUploadBatch;
use App\Models\Alert;
use App\Models\StatusHistory;
use App\Models\UploadBatch;
use App\Services\Upload\ConfirmImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

class UploadBatchController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = UploadBatch::query()->with('uploader')->latest('id');

        if ($status = $request->query('status')) {
            $q->where('status', $status);
        }
        if ($search = $request->query('search')) {
            $q->where('file_name', 'like', "%{$search}%");
        }

        $perPage = min(100, max(1, (int) $request->query('per_page', 25)));

        return UploadBatchResource::collection($q->paginate($perPage))->response();
    }

    /** Upload an .xlsx invoice file → stored + queued for parsing/validation. */
    public function store(UploadInvoiceFileRequest $request): JsonResponse
    {
        $file = $request->file('file');
        $path = $file->store('uploads', 'local');

        $batch = UploadBatch::create([
            'file_name' => $file->getClientOriginalName(),
            'storage_path' => $path,
            'excel_mapping_id' => $request->input('excel_mapping_id'),
            'uploaded_by' => $request->user()->id,
            'status' => UploadBatchStatus::PARSING,
            'progress_pct' => 0,
        ]);

        ParseUploadBatch::dispatch($batch->id);

        return response()->json(['data' => new UploadBatchResource($batch->fresh()->load('mapping'))], 201);
    }

    public function show(UploadBatch $uploadBatch): JsonResponse
    {
        return response()->json(['data' => new UploadBatchResource($uploadBatch->load(['mapping', 'uploader']))]);
    }

    /** Paginated rows of a batch, optionally filtered by status (OK/ERROR/DUPLICATE/HOLD). */
    public function rows(Request $request, UploadBatch $uploadBatch): JsonResponse
    {
        $q = $uploadBatch->rows()->orderBy('row_number');

        if ($status = $request->query('status')) {
            $q->where('status', $status);
        }
        if ($search = $request->query('search')) {
            $q->where('invoice_no', 'like', "%{$search}%");
        }

        $perPage = min(200, max(1, (int) $request->query('per_page', 100)));

        return UploadRowResource::collection($q->paginate($perPage))->response();
    }

    /** Confirm import: OK rows become invoices/lines and processing is queued. */
    public function confirm(UploadBatch $uploadBatch, ConfirmImportService $confirm): JsonResponse
    {
        $created = $confirm->confirm($uploadBatch, auth()->id());

        return response()->json(['data' => [
            'invoices_created' => $created,
            'batch' => new UploadBatchResource($uploadBatch->fresh()),
        ]]);
    }

    public function cancel(UploadBatch $uploadBatch): JsonResponse
    {
        if ($uploadBatch->status === UploadBatchStatus::CONFIRMED) {
            throw new BusinessRuleException('A confirmed batch cannot be cancelled.', 'BATCH_ALREADY_CONFIRMED');
        }

        $uploadBatch->update(['status' => UploadBatchStatus::CANCELLED]);

        return response()->json(['data' => new UploadBatchResource($uploadBatch->fresh())]);
    }

    /**
     * Permanently delete an upload that never created invoices (FAILED, CANCELLED or VALIDATED),
     * together with its rows, alerts, status history and the stored Excel file.
     * A batch still parsing can be deleted only once it looks stuck (no progress for 10 minutes).
     */
    public function destroy(UploadBatch $uploadBatch): JsonResponse
    {
        if ($uploadBatch->status === UploadBatchStatus::CONFIRMED) {
            throw new BusinessRuleException(
                'A confirmed upload cannot be deleted: its invoices are already in the system.',
                'BATCH_ALREADY_CONFIRMED',
            );
        }
        if ($uploadBatch->status === UploadBatchStatus::PARSING && $uploadBatch->updated_at->gt(now()->subMinutes(10))) {
            throw new BusinessRuleException(
                'This file is still being processed. Wait for it to finish, or delete it after 10 minutes if it is stuck.',
                'BATCH_STILL_PARSING',
            );
        }

        $storagePath = $uploadBatch->storage_path;

        DB::transaction(function () use ($uploadBatch) {
            StatusHistory::query()
                ->where('entity_type', UploadBatch::statusEntityType())
                ->where('entity_id', $uploadBatch->id)
                ->delete();
            Alert::query()
                ->where('entity_type', class_basename(UploadBatch::class))
                ->where('entity_id', $uploadBatch->id)
                ->delete();
            $uploadBatch->delete(); // upload_rows are removed by the foreign key cascade
        });

        if ($storagePath) {
            Storage::disk('local')->delete($storagePath);
        }

        return response()->json(['data' => ['deleted' => true]]);
    }

    /** Download ERROR/DUPLICATE/HOLD rows as Excel for fixing (brief §7.2 step 4). */
    public function errors(UploadBatch $uploadBatch)
    {
        return Excel::download(new UploadErrorRowsExport($uploadBatch), 'upload-'.$uploadBatch->id.'-errors.xlsx');
    }
}
