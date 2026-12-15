<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Audit trail (status_history), alerts, and idempotency keys for offline driver sync.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('status_history', function (Blueprint $t) {
            $t->id();
            $t->string('entity_type', 50);
            $t->unsignedBigInteger('entity_id');
            $t->string('from_status', 20)->nullable();
            $t->string('to_status', 20);
            $t->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestampTz('changed_at')->useCurrent();
            $t->text('note')->nullable();
            $t->index(['entity_type', 'entity_id']);
        });

        Schema::create('alerts', function (Blueprint $t) {
            $t->id();
            $t->string('type', 50)->index();
            $t->string('entity_type', 50)->nullable();
            $t->unsignedBigInteger('entity_id')->nullable();
            $t->text('message');
            $t->string('recipient_role', 30)->nullable()->index();
            $t->foreignId('recipient_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->jsonb('sent_via')->default(DB::raw("'[\"app\"]'::jsonb"));
            $t->timestampTz('sent_at')->nullable();
            $t->timestampTz('read_at')->nullable();
            $t->timestampTz('resolved_at')->nullable();
            $t->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestampsTz();
            $t->index(['entity_type', 'entity_id']);
        });
        DB::statement('CREATE INDEX alerts_open_idx ON alerts (created_at) WHERE resolved_at IS NULL');

        Schema::create('idempotency_keys', function (Blueprint $t) {
            $t->id();
            $t->string('key', 100)->unique();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('endpoint');
            $t->smallInteger('response_code');
            $t->jsonb('response_json')->nullable();
            $t->timestampTz('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
        Schema::dropIfExists('alerts');
        Schema::dropIfExists('status_history');
    }
};
