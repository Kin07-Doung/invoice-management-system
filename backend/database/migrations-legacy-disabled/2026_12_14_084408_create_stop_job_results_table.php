<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stop_job_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_stop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('delivery_job_id')->constrained()->cascadeOnDelete();
            $table->enum('result', ['DELIVERED', 'PARTIAL', 'FAILED']);
            $table->jsonb('accepted_qty_json')->nullable();
            $table->jsonb('returned_qty_json')->nullable();
            $table->string('return_reason')->nullable();
            $table->timestampsTz();

            $table->unique(['trip_stop_id', 'delivery_job_id']);
            $table->index('delivery_job_id');
            $table->index('accepted_qty_json', null, false, 'gin');
            $table->index('returned_qty_json', null, false, 'gin');
        });

        DB::statement("ALTER TABLE stop_job_results ADD CONSTRAINT stop_job_results_result_check CHECK (result IN ('DELIVERED','PARTIAL','FAILED'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('stop_job_results');
    }
};
