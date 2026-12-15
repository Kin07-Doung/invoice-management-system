<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->enum('delivery_type', ['F', 'C', 'N']);
            $table->decimal('total_cartons', 12, 3)->default(0);
            $table->decimal('total_kg', 12, 2)->default(0);
            $table->date('scheduled_date')->nullable();
            $table->enum('status', [
                'PENDING', 'SCHEDULED', 'ASSIGNED', 'PICKED', 'LOADED',
                'OUT_FOR_DELIVERY', 'DELIVERED', 'PARTIAL', 'FAILED', 'RESCHEDULED',
            ])->default('PENDING');
            $table->foreignId('trip_stop_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('attempt_no')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->softDeletes();

            $table->index(['scheduled_date', 'status']);
            $table->index(['delivery_type', 'status']);
            $table->index('trip_stop_id');
        });

        DB::statement('ALTER TABLE delivery_jobs ADD CONSTRAINT delivery_jobs_total_cartons_check CHECK (total_cartons >= 0)');
        DB::statement('ALTER TABLE delivery_jobs ADD CONSTRAINT delivery_jobs_total_kg_check CHECK (total_kg >= 0)');
        DB::statement("ALTER TABLE delivery_jobs ADD CONSTRAINT delivery_jobs_status_check CHECK (status IN ('PENDING','SCHEDULED','ASSIGNED','PICKED','LOADED','OUT_FOR_DELIVERY','DELIVERED','PARTIAL','FAILED','RESCHEDULED'))");
        DB::statement("ALTER TABLE delivery_jobs ADD CONSTRAINT delivery_jobs_delivery_type_check CHECK (delivery_type IN ('F','C','N'))");

        // Partial index for open jobs
        DB::statement("CREATE INDEX idx_delivery_jobs_open ON delivery_jobs (scheduled_date, delivery_type) WHERE status IN ('SCHEDULED','ASSIGNED','PICKED','LOADED','OUT_FOR_DELIVERY')");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS idx_delivery_jobs_open');
        Schema::dropIfExists('delivery_jobs');
    }
};
