<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Live delivery map: the driver app sends the phone's position while a trip is ON_ROAD.
 * trips.last_* holds the latest point (fast map load); trip_locations keeps the trail.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $t) {
            $t->decimal('last_lat', 10, 7)->nullable();
            $t->decimal('last_lng', 10, 7)->nullable();
            $t->timestampTz('last_location_at')->nullable();
        });

        Schema::create('trip_locations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $t->decimal('lat', 10, 7);
            $t->decimal('lng', 10, 7);
            $t->decimal('accuracy_m', 8, 1)->nullable();
            $t->timestampTz('recorded_at');
            $t->index(['trip_id', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_locations');
        Schema::table('trips', function (Blueprint $t) {
            $t->dropColumn(['last_lat', 'last_lng', 'last_location_at']);
        });
    }
};
