<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trucks', function (Blueprint $table) {
            $table->id();
            $table->string('plate_no')->unique();
            $table->enum('truck_type', ['FREEZER', 'CHILL', 'NORMAL']);
            $table->unsignedInteger('capacity_cartons')->default(0);
            $table->decimal('capacity_kg', 10, 2)->default(0);
            $table->unsignedSmallInteger('max_stops')->default(20);
            $table->foreignId('default_driver_id')->nullable()->constrained('drivers')->nullOnDelete();
            $table->boolean('active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->softDeletes();

            $table->index(['active', 'truck_type']);
        });

        DB::statement("ALTER TABLE trucks ADD CONSTRAINT trucks_truck_type_check CHECK (truck_type IN ('FREEZER','CHILL','NORMAL'))");
        DB::statement('ALTER TABLE trucks ADD CONSTRAINT trucks_capacity_cartons_check CHECK (capacity_cartons >= 0)');
        DB::statement('ALTER TABLE trucks ADD CONSTRAINT trucks_capacity_kg_check CHECK (capacity_kg >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('trucks');
    }
};
