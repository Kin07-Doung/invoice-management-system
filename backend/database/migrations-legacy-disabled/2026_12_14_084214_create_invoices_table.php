<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_no')->unique();
            $table->date('invoice_date');
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_address_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2)->default(0);
            $table->enum('payment_terms', ['COD', 'CREDIT'])->default('COD');
            $table->foreignId('batch_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('status', [
                'UPLOADED', 'SCHEDULED', 'ON_TRIP', 'DELIVERED',
                'PARTIAL', 'FAILED', 'INVOICE_RETURNED', 'PAID', 'CLOSED',
            ])->default('UPLOADED');
            $table->date('delivery_date')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->softDeletes();

            $table->index(['customer_id', 'status']);
            $table->index(['delivery_date', 'status']);
            $table->index('invoice_date');
        });

        DB::statement('ALTER TABLE invoices ADD CONSTRAINT invoices_amount_check CHECK (amount >= 0)');
        DB::statement("ALTER TABLE invoices ADD CONSTRAINT invoices_status_check CHECK (status IN ('UPLOADED','SCHEDULED','ON_TRIP','DELIVERED','PARTIAL','FAILED','INVOICE_RETURNED','PAID','CLOSED'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
