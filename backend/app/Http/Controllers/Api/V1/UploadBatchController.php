<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CustomColumnTable;
use App\Enums\UploadBatchStatus;
use App\Exceptions\BusinessRuleException;
use App\Exports\UploadErrorRowsExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UploadInvoiceFileRequest;
use App\Http\Resources\UploadBatchResource;
use App\Http\Resources\UploadRowResource;
use App\Jobs\ParseUploadBatch;
use App\Models\Alert;
use App\Models\CustomColumn;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Product;
use App\Models\StatusHistory;
use App\Models\UploadBatch;
use App\Models\UploadRow;
use App\Services\Upload\ConfirmImportService;
use App\Services\Upload\FixSuggestionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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
            $q->whereLike('file_name', "%{$search}%");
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
            $q->whereLike('invoice_no', "%{$search}%");
        }

        $perPage = min(200, max(1, (int) $request->query('per_page', 100)));
        $rows = $q->paginate($perPage);
        $this->attachNames($rows->getCollection());

        return UploadRowResource::collection($rows)->response();
    }

    /**
     * Add the customer, branch and product names (and custom column labels) for the codes in
     * these rows, so the preview reads "Seoul Garden Restaurant" instead of only "CUST-001".
     *
     * @param  Collection<int, UploadRow>  $rows
     */
    private function attachNames($rows): void
    {
        $mapped = $rows->map(fn (UploadRow $row) => (array) ($row->mapped_json ?? []));
        $codes = fn (string $field) => $mapped->pluck($field)
            ->merge($mapped->pluck('lines')->filter(fn ($lines) => is_array($lines))->flatten(1)->pluck($field))
            ->filter(fn ($v) => is_string($v) && $v !== '')->unique()->values();

        $customers = Customer::query()->whereIn('customer_code', $codes('customer_code'))->pluck('name', 'customer_code');
        $branches = CustomerAddress::query()->whereIn('address_code', $codes('address_code'))
            ->get(['address_code', 'branch_name', 'address_text'])->keyBy('address_code');
        $products = Product::query()->whereIn('item_code', $codes('item_code'))->pluck('name', 'item_code');
        $customLabels = CustomColumn::query()->where('table_name', CustomColumnTable::INVOICES->value)->get()
            ->mapWithKeys(fn (CustomColumn $c) => [$c->key => $c->label]);

        foreach ($rows as $row) {
            $row->setAttribute('names', [
                'customers' => $customers,
                'branches' => $branches->map(fn ($b) => trim(($b->branch_name ?? '').' · '.($b->address_text ?? ''), ' ·')),
                'products' => $products,
                'custom_labels' => $customLabels,
            ]);
        }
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

    /** Ask the AI which existing customer/product each unknown code in this upload most likely means. */
    public function fixSuggestions(UploadBatch $uploadBatch, FixSuggestionService $fixes): JsonResponse
    {
        return response()->json(['data' => $fixes->suggest($uploadBatch)]);
    }

    /** Accept a fix (unknown code → existing code) and check the file again. */
    public function applyFix(Request $request, UploadBatch $uploadBatch, FixSuggestionService $fixes): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'in:customer,item'],
            'from' => ['required', 'string', 'max:100'],
            'to' => ['required', 'string', 'max:100'],
        ]);

        $batch = $fixes->apply($uploadBatch, $data['kind'], $data['from'], $data['to']);

        return response()->json(['data' => new UploadBatchResource($batch)]);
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
