<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\InvoiceStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RecordInvoiceReturnRequest;
use App\Http\Resources\InvoiceResource;
use App\Models\Invoice;
use App\Models\InvoiceReturn;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InvoiceReturnController extends Controller
{
    /** Delivered invoices whose signed copy has not been returned yet. */
    public function index(Request $request): JsonResponse
    {
        $q = Invoice::query()
            ->whereIn('status', [InvoiceStatus::DELIVERED->value, InvoiceStatus::PARTIAL->value])
            ->whereDoesntHave('invoiceReturn')
            ->with(['customer', 'jobs.stop.trip.driver'])
            ->latest('id');

        if ($search = $request->query('search')) {
            $q->where(fn ($w) => $w->where('invoice_no', 'like', "%{$search}%")
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$search}%")));
        }
        if ($from = $request->query('date_from')) {
            $q->whereDate('delivery_date', '>=', $from);
        }
        if ($to = $request->query('date_to')) {
            $q->whereDate('delivery_date', '<=', $to);
        }

        $perPage = min(100, max(1, (int) $request->query('per_page', 25)));

        return InvoiceResource::collection($q->paginate($perPage))->response();
    }

    /** Accounting confirms the signed invoice copy was received. */
    public function store(RecordInvoiceReturnRequest $request): JsonResponse
    {
        $invoice = Invoice::findOrFail($request->validated()['invoice_id']);

        $return = DB::transaction(function () use ($request, $invoice) {
            $return = InvoiceReturn::firstOrCreate(
                ['invoice_id' => $invoice->id],
                [
                    'returned_at' => now(),
                    'received_by' => $request->user()->id,
                    'note' => $request->validated()['note'] ?? null,
                ],
            );

            if ($invoice->status === InvoiceStatus::DELIVERED) {
                $invoice->withStatusNote('Signed invoice copy returned.');
                $invoice->status = InvoiceStatus::INVOICE_RETURNED;
                $invoice->save();
            }

            return $return;
        });

        return response()->json(['data' => [
            'id' => $return->id,
            'invoice_id' => $return->invoice_id,
            'returned_at' => $return->returned_at,
            'received_by' => $return->received_by,
            'invoice_status' => $invoice->fresh()->status?->value,
        ]], $return->wasRecentlyCreated ? 201 : 200);
    }
}
