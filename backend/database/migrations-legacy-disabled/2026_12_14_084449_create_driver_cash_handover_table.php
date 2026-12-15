<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('driver_cash_handover', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->decimal('expected_amount', 12, 2)->default(0);
            $table->decimal('received_amount', 12, 2)->default(0);
            $table->decimal('difference', 12, 2)->default(0);
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('received_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->softDeletes();

            $table->unique('trip_id');
        });

        DB::statement('ALTER TABLE driver_cash_handover ADD CONSTRAINT driver_cash_handover_expected_amount_check CHECK (expected_amount >= 0)');
        DB::statement('ALTER TABLE driver_cash_handover ADD CONSTRAINT driver_cash_handover_received_amount_check CHECK (received_amount >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('driver_cash_handover');
    }
};
