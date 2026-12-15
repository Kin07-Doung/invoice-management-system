<?php

use App\Enums\DeliveryType;
use App\Enums\ExcelLayout;
use App\Enums\PaymentTerms;
use App\Enums\TruckType;
use App\Support\Pg;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Master data: zones, products, customers (+addresses), drivers, trucks, holidays, settings, excel mappings.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('zones', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100)->unique();
            $t->integer('route_order')->default(0)->index();
            $t->text('notes')->nullable();
            $t->boolean('active')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestampsTz();
            $t->softDeletesTz();
        });

        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->string('item_code', 50)->unique();
            $t->string('name');
            $t->char('delivery_type', 1)->nullable()->index();
            $t->string('unit', 20)->default('PCS');
            $t->decimal('carton_qty', 12, 3)->default(1);
            $t->decimal('weight_kg', 12, 3)->default(0);
            $t->decimal('volume_carton_equiv', 12, 3)->nullable();
            $t->boolean('active')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestampsTz();
            $t->softDeletesTz();
        });
        Pg::checkIn('products', 'delivery_type', DeliveryType::values(), nullable: true);
        Pg::check('products', 'products_carton_qty_positive', 'carton_qty > 0');
        Pg::check('products', 'products_weight_nonneg', 'weight_kg >= 0');

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->string('customer_code', 50)->unique();
            $t->string('name');
            $t->string('phone', 50)->nullable();
            $t->string('telegram_chat_id', 50)->nullable();
            $t->string('payment_terms', 10)->default(PaymentTerms::COD->value);
            $t->integer('credit_days')->default(0);
            $t->decimal('credit_limit', 12, 2)->default(0);
            $t->time('default_receiving_start')->nullable();
            $t->time('default_receiving_end')->nullable();
            $t->jsonb('delivery_days')->default(DB::raw("'[]'::jsonb")); // ISO weekdays 1=Mon..7=Sun; [] = any
            $t->foreignId('salesperson_id')->nullable()->constrained('users')->nullOnDelete();
            $t->boolean('active')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestampsTz();
            $t->softDeletesTz();
        });
        Pg::checkIn('customers', 'payment_terms', PaymentTerms::values());
        Pg::check('customers', 'customers_credit_nonneg', 'credit_days >= 0 AND credit_limit >= 0');
        Pg::gin('customers', 'delivery_days');

        Schema::create('customer_addresses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->string('branch_name', 150)->nullable();
            $t->string('address_code', 50)->nullable(); // matches Excel branch / delivery_address_code
            $t->text('address_text')->nullable();
            $t->decimal('lat', 10, 7)->nullable();
            $t->decimal('lng', 10, 7)->nullable();
            $t->foreignId('zone_id')->nullable()->constrained()->restrictOnDelete();
            $t->time('receiving_start')->nullable();
            $t->time('receiving_end')->nullable();
            $t->boolean('is_default')->default(false);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestampsTz();
            $t->softDeletesTz();
            $t->unique(['customer_id', 'address_code']);
        });
        DB::statement('CREATE UNIQUE INDEX customer_addresses_one_default ON customer_addresses (customer_id) WHERE is_default AND deleted_at IS NULL');

        Schema::create('drivers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $t->string('name');
            $t->string('phone', 50)->nullable();
            $t->string('telegram_chat_id', 50)->nullable();
            $t->boolean('active')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestampsTz();
            $t->softDeletesTz();
        });

        Schema::create('trucks', function (Blueprint $t) {
            $t->id();
            $t->string('plate_no', 30)->unique();
            $t->string('truck_type', 10)->index();
            $t->decimal('capacity_cartons', 12, 3);
            $t->decimal('capacity_kg', 12, 3);
            $t->integer('max_stops')->nullable(); // null = settings.default_max_stops
            $t->foreignId('default_driver_id')->nullable()->constrained('drivers')->nullOnDelete();
            $t->boolean('active')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestampsTz();
            $t->softDeletesTz();
        });
        Pg::checkIn('trucks', 'truck_type', TruckType::values());
        Pg::check('trucks', 'trucks_capacity_positive', 'capacity_cartons > 0 AND capacity_kg > 0 AND (max_stops IS NULL OR max_stops > 0)');

        Schema::create('holidays', function (Blueprint $t) {
            $t->id();
            $t->date('date')->unique();
            $t->string('name');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestampsTz();
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->string('key', 100)->unique();
            $t->jsonb('value')->nullable();
            $t->string('description')->nullable();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestampsTz();
        });

        Schema::create('excel_mappings', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100)->unique();
            $t->string('layout', 10)->default(ExcelLayout::LINE->value);
            $t->string('sheet_name', 100)->nullable(); // null = first sheet
            $t->integer('header_row')->default(1);
            $t->jsonb('mapping'); // {"invoice_no": "Invoice No.", ...}
            $t->string('date_format', 30)->nullable(); // e.g. d/m/Y; null = auto
            $t->boolean('is_default')->default(false);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestampsTz();
            $t->softDeletesTz();
        });
        Pg::checkIn('excel_mappings', 'layout', ExcelLayout::values());
        Pg::check('excel_mappings', 'excel_mappings_header_row_positive', 'header_row >= 1');
    }

    public function down(): void
    {
        foreach (['excel_mappings', 'settings', 'holidays', 'trucks', 'drivers', 'customer_addresses', 'customers', 'products', 'zones'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
