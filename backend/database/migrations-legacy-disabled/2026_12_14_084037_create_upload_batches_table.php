<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('upload_batches', function (Blueprint $table) {
            $table->id();
            $table->string('file_name');
            $table->string('storage_path');
            $table->foreignId('uploaded_by')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('ok_rows')->default(0);
            $table->unsignedInteger('error_rows')->default(0);
            $table->unsignedInteger('duplicate_rows')->default(0);
            $table->enum('status', ['UPLOADING', 'VALIDATING', 'VALIDATED', 'CONFIRMED', 'CANCELLED'])->default('UPLOADING');
            $table->jsonb('validation_summary')->nullable();
            $table->timestampsTz();
            $table->softDeletes();

            $table->index(['uploaded_by', 'created_at']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('upload_batches');
    }
};
