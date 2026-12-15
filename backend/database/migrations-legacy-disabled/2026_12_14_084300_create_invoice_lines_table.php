<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->decimal('qty', 12, 3)->default(0);
            $table->string('unit')->default('carton');
            $table->decimal('amount', 12, 2)->default(0);
            $table->enum('delivery_type', ['F', 'C', 'N']);
            $table->timestampsTz();

            $table->index(['invoice_id', 'delivery_type']);
            $table->index('product_id');
        });

        DB::statement('ALTER TABLE invoice_lines ADD CONSTRAINT invoice_lines_qty_check CHECK (qty >= 0)');
        DB::statement('ALTER TABLE invoice_lines ADD CONSTRAINT invoice_lines_amount_check CHECK (amount >= 0)');
        DB::statement("ALTER TABLE invoice_lines ADD CONSTRAINT invoice_lines_delivery_type_check CHECK (delivery_type IN ('F','C','N'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_lines');
    }
};
