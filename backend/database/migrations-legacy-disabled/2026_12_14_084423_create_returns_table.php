<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_job_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->decimal('qty', 12, 3)->default(0);
            $table->enum('reason', ['MELTED', 'WARM', 'DAMAGED', 'WRONG_ITEM', 'REFUSED', 'OTHER']);
            $table->string('photo_path')->nullable();
            $table->string('credit_note_no')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->softDeletes();

            $table->index('delivery_job_id');
            $table->index('reason');
        });

        DB::statement('ALTER TABLE returns ADD CONSTRAINT returns_qty_check CHECK (qty >= 0)');
        DB::statement("ALTER TABLE returns ADD CONSTRAINT returns_reason_check CHECK (reason IN ('MELTED','WARM','DAMAGED','WRONG_ITEM','REFUSED','OTHER'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('returns');
    }
};
