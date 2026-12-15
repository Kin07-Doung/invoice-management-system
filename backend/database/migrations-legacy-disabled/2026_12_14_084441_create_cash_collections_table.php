<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_collections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_stop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2)->default(0);
            $table->enum('method', ['CASH', 'ABA', 'BANK', 'OTHER'])->default('CASH');
            $table->string('reference')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->softDeletes();

            $table->index(['trip_stop_id', 'invoice_id']);
            $table->index('invoice_id');
        });

        DB::statement('ALTER TABLE cash_collections ADD CONSTRAINT cash_collections_amount_check CHECK (amount >= 0)');
        DB::statement("ALTER TABLE cash_collections ADD CONSTRAINT cash_collections_method_check CHECK (method IN ('CASH','ABA','BANK','OTHER'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_collections');
    }
};
