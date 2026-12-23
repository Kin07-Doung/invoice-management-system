<?php

use App\Enums\TruckType;
use App\Support\Pg;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Driver type (Dry / Frozen / Chill): which truck type a driver drives. Stored with the
 * TruckType values (NORMAL = Dry, FREEZER = Frozen, CHILL = Chill). Null = any type.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('drivers', function (Blueprint $t) {
            $t->string('driver_type', 10)->nullable()->index()->after('phone');
        });
        Pg::checkIn('drivers', 'driver_type', TruckType::values(), nullable: true);

        // Backfill: a driver takes the type of the truck they are the default driver of.
        DB::statement(<<<'SQL'
            UPDATE drivers d
               SET driver_type = t.truck_type
              FROM trucks t
             WHERE t.default_driver_id = d.id
               AND t.deleted_at IS NULL
               AND d.driver_type IS NULL
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE drivers DROP CONSTRAINT IF EXISTS drivers_driver_type_check');
        Schema::table('drivers', function (Blueprint $t) {
            $t->dropIndex(['driver_type']);
            $t->dropColumn('driver_type');
        });
    }
};
