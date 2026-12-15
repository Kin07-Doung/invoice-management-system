<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trips', function (Blueprint $table) {
            $table->id();
            $table->string('trip_no')->unique();
            $table->date('trip_date');
            $table->enum('delivery_type', ['F', 'C', 'N']);
            $table->foreignId('truck_id')->constrained()->cascadeOnDelete();
            $table->foreignId('driver_id')->constrained()->cascadeOnDelete();
            $table->enum('status', [
                'PLANNED', 'APPROVED', 'LOADING', 'ON_ROAD', 'COMPLETED', 'CLOSED',
            ])->default('PLANNED');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->decimal('temp_at_loading', 5, 2)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->softDeletes();

            $table->index(['trip_date', 'delivery_type', 'status']);
            $table->index(['driver_id', 'status']);
            $table->index('truck_id');
        });

        DB::statement("ALTER TABLE trips ADD CONSTRAINT trips_delivery_type_check CHECK (delivery_type IN ('F','C','N'))");
        DB::statement("ALTER TABLE trips ADD CONSTRAINT trips_status_check CHECK (status IN ('PLANNED','APPROVED','LOADING','ON_ROAD','COMPLETED','CLOSED'))");

        DB::statement("CREATE INDEX idx_trips_active ON trips (trip_date, delivery_type) WHERE status IN ('PLANNED','APPROVED','LOADING','ON_ROAD')");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS idx_trips_active');
        Schema::dropIfExists('trips');
    }
};
