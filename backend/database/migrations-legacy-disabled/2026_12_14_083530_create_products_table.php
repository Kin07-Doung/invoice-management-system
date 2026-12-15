<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('item_code')->unique();
            $table->string('name');
            $table->enum('delivery_type', ['F', 'C', 'N']);
            $table->string('unit')->default('carton');
            $table->unsignedInteger('carton_qty')->default(1);
            $table->decimal('weight_kg', 10, 3)->default(0);
            $table->decimal('volume_carton_equiv', 10, 3)->default(1);
            $table->boolean('active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->softDeletes();

            $table->index(['active', 'delivery_type']);
        });

        // Add CHECK constraints via raw SQL
        DB::statement("ALTER TABLE products ADD CONSTRAINT products_delivery_type_check CHECK (delivery_type IN ('F','C','N'))");
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_weight_kg_check CHECK (weight_kg >= 0)');
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_volume_carton_equiv_check CHECK (volume_carton_equiv >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
