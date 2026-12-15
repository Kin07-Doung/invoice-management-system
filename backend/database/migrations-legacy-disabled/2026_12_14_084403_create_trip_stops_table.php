<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trip_stops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('stop_sequence');
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_address_id')->constrained()->cascadeOnDelete();
            $table->enum('status', ['PENDING', 'ARRIVED', 'DONE', 'FAILED'])->default('PENDING');
            $table->timestampTz('arrived_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->decimal('gps_lat', 10, 7)->nullable();
            $table->decimal('gps_lng', 10, 7)->nullable();
            $table->string('receiver_name')->nullable();
            $table->string('signature_path')->nullable();
            $table->jsonb('photo_paths')->nullable();
            $table->string('failure_reason')->nullable();
            $table->text('notes')->nullable();
            $table->timestampsTz();
            $table->softDeletes();

            $table->unique(['trip_id', 'stop_sequence']);
            $table->index(['trip_id', 'status']);
            $table->index('customer_id');
            $table->index('photo_paths', null, false, 'gin');
        });

        DB::statement("ALTER TABLE trip_stops ADD CONSTRAINT trip_stops_status_check CHECK (status IN ('PENDING','ARRIVED','DONE','FAILED'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_stops');
    }
};
