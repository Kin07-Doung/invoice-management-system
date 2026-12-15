<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alerts', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->string('entity_type')->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->text('message');
            $table->string('recipient_role')->nullable();
            $table->foreignId('recipient_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('sent_via', ['IN_APP', 'TELEGRAM', 'BOTH'])->default('IN_APP');
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('resolved_at')->nullable();
            $table->boolean('is_read')->default(false);
            $table->timestampsTz();

            $table->index(['recipient_role', 'is_read', 'created_at']);
            $table->index(['recipient_user_id', 'is_read']);
            $table->index(['entity_type', 'entity_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alerts');
    }
};
