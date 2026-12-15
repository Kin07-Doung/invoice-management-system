<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('upload_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->jsonb('raw_json');
            $table->enum('status', ['OK', 'ERROR', 'DUPLICATE', 'HOLD'])->default('OK');
            $table->jsonb('error_messages')->nullable();
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->timestampsTz();

            $table->index(['batch_id', 'status']);
            $table->index(['batch_id', 'row_number']);
            $table->index('error_messages', null, false, 'gin');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('upload_rows');
    }
};
