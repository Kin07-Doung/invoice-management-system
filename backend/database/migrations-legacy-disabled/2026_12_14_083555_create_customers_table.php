<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('customer_code')->unique();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->string('telegram_chat_id')->nullable();
            $table->enum('payment_terms', ['COD', 'CREDIT'])->default('COD');
            $table->unsignedInteger('credit_days')->default(0);
            $table->decimal('credit_limit', 12, 2)->default(0);
            $table->time('default_receiving_start')->nullable();
            $table->time('default_receiving_end')->nullable();
            $table->jsonb('delivery_days')->nullable();
            $table->boolean('active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->softDeletes();

            $table->index(['active', 'payment_terms']);
            $table->index('delivery_days');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
