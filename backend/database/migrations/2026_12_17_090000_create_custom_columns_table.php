<?php

use App\Enums\CustomColumnTable;
use App\Enums\CustomColumnType;
use App\Support\Pg;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Columns that an admin adds to the customer, product and invoice lists, and the values typed in them.
 */
return new class extends Migration
{
    private const TABLES = ['customers', 'products', 'invoices'];

    public function up(): void
    {
        Schema::create('custom_columns', function (Blueprint $t) {
            $t->id();
            $t->string('table_name', 20)->index();
            $t->string('label', 60);
            $t->string('type', 10);
            $t->jsonb('options')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestampsTz();
            $t->softDeletesTz();
        });
        Pg::checkIn('custom_columns', 'table_name', CustomColumnTable::values());
        Pg::checkIn('custom_columns', 'type', CustomColumnType::values());

        foreach (self::TABLES as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->jsonb('custom_fields')->nullable());
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('custom_fields'));
        }
        Schema::dropIfExists('custom_columns');
    }
};
