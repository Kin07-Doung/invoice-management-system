<?php

use App\Enums\DeliveryType;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentTerms;
use App\Enums\UploadBatchStatus;
use App\Enums\UploadRowStatus;
use App\Support\Pg;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Excel upload batches/rows and the invoices they create.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('upload_batches', function (Blueprint $t) {
            $t->id();
            $t->string('file_name');
            $t->string('storage_path');
            $t->foreignId('excel_mapping_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->integer('total_rows')->default(0);
            $t->integer('ok_rows')->default(0);
            $t->integer('error_rows')->default(0);
            $t->integer('duplicate_rows')->default(0);
            $t->integer('hold_rows')->default(0);
            $t->integer('invoices_created')->default(0);
            $t->string('status', 12)->default(UploadBatchStatus::PARSING->value)->index();
            $t->smallInteger('progress_pct')->default(0);
            $t->text('failure_message')->nullable();
            $t->timestampTz('confirmed_at')->nullable();
            $t->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestampsTz();
        });
        Pg::checkIn('upload_batches', 'status', UploadBatchStatus::values());

        Schema::create('upload_rows', function (Blueprint $t) {
            $t->id();
            $t->foreignId('batch_id')->constrained('upload_batches')->cascadeOnDelete();
            $t->integer('row_number');
            $t->string('invoice_no', 50)->nullable()->index();
            $t->jsonb('raw_json');
            $t->jsonb('mapped_json')->nullable();
            $t->string('status', 10);
            $t->jsonb('error_messages')->default(DB::raw("'[]'::jsonb"));
            $t->unsignedBigInteger('invoice_id')->nullable()->index(); // FK added below
            $t->timestampsTz();
            $t->index(['batch_id', 'status']);
        });
        Pg::checkIn('upload_rows', 'status', UploadRowStatus::values());

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->string('invoice_no', 50)->unique();
            $t->date('invoice_date')->index();
            $t->foreignId('customer_id')->constrained()->restrictOnDelete();
            $t->foreignId('customer_address_id')->constrained()->restrictOnDelete();
            $t->decimal('amount', 12, 2);
            $t->string('payment_terms', 10);
            $t->foreignId('batch_id')->nullable()->constrained('upload_batches')->nullOnDelete();
            $t->string('status', 20)->default(InvoiceStatus::UPLOADED->value)->index();
            $t->date('delivery_date')->nullable()->index();
            $t->date('due_date')->nullable();
            $t->text('remarks')->nullable();
            $t->timestampTz('imported_at');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestampsTz();
            $t->softDeletesTz();
            $t->index('customer_id');
        });
        Pg::checkIn('invoices', 'status', InvoiceStatus::values());
        Pg::checkIn('invoices', 'payment_terms', PaymentTerms::values());
        Pg::check('invoices', 'invoices_amount_nonneg', 'amount >= 0');

        Schema::table('upload_rows', function (Blueprint $t) {
            $t->foreign('invoice_id')->references('id')->on('invoices')->nullOnDelete();
        });

        Schema::create('invoice_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $t->integer('line_no');
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->decimal('qty', 12, 3);
            $t->string('unit', 20);
            $t->decimal('amount', 12, 2)->nullable();
            $t->char('delivery_type', 1);
            $t->decimal('cartons', 12, 3)->default(0);
            $t->decimal('weight_kg', 12, 3)->default(0);
            $t->timestampsTz();
            $t->index(['invoice_id', 'delivery_type']);
        });
        Pg::checkIn('invoice_lines', 'delivery_type', DeliveryType::values());
        Pg::check('invoice_lines', 'invoice_lines_qty_positive', 'qty > 0');
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_lines');
        Schema::table('upload_rows', fn (Blueprint $t) => $t->dropForeign(['invoice_id']));
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('upload_rows');
        Schema::dropIfExists('upload_batches');
    }
};
