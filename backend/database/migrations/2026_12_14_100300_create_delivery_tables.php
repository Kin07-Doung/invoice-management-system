<?php

use App\Enums\DeliveryType;
use App\Enums\JobStatus;
use App\Enums\PaymentMethod;
use App\Enums\ReturnReason;
use App\Enums\StopJobResult;
use App\Enums\StopStatus;
use App\Enums\TripStatus;
use App\Support\Pg;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Trips, stops, delivery jobs, proof-of-delivery results, returns, cash, handovers, invoice returns, payments.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trips', function (Blueprint $t) {
            $t->id();
            $t->string('trip_no', 40)->unique();
            $t->date('trip_date')->index();
            $t->char('delivery_type', 1);
            $t->foreignId('truck_id')->constrained()->restrictOnDelete();
            $t->foreignId('driver_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status', 12)->default(TripStatus::PLANNED->value)->index();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestampTz('approved_at')->nullable();
            $t->timestampTz('started_at')->nullable();
            $t->timestampTz('completed_at')->nullable();
            $t->decimal('temp_at_loading', 5, 1)->nullable();
            $t->decimal('planned_cartons', 12, 3)->default(0);
            $t->decimal('planned_kg', 12, 3)->default(0);
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestampsTz();
            $t->softDeletesTz();
            $t->index(['trip_date', 'delivery_type', 'status']);
        });
        Pg::checkIn('trips', 'delivery_type', DeliveryType::values());
        Pg::checkIn('trips', 'status', TripStatus::values());

        Schema::create('trip_stops', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $t->integer('stop_sequence');
            $t->foreignId('customer_id')->constrained()->restrictOnDelete();
            $t->foreignId('customer_address_id')->constrained()->restrictOnDelete();
            $t->string('status', 10)->default(StopStatus::PENDING->value);
            $t->timestampTz('arrived_at')->nullable();
            $t->timestampTz('completed_at')->nullable();
            $t->decimal('gps_lat', 10, 7)->nullable();
            $t->decimal('gps_lng', 10, 7)->nullable();
            $t->string('receiver_name', 150)->nullable();
            $t->string('signature_path')->nullable();
            $t->jsonb('photo_paths')->default(DB::raw("'[]'::jsonb"));
            $t->string('failure_reason', 100)->nullable();
            $t->text('notes')->nullable();
            $t->timestampsTz();
            $t->index('trip_id');
        });
        Pg::checkIn('trip_stops', 'status', StopStatus::values());
        // Deferrable so stops can be re-sequenced inside one transaction.
        DB::statement('ALTER TABLE trip_stops ADD CONSTRAINT trip_stops_trip_sequence_unique UNIQUE (trip_id, stop_sequence) DEFERRABLE INITIALLY DEFERRED');

        Schema::create('delivery_jobs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $t->char('delivery_type', 1);
            $t->decimal('total_cartons', 12, 3)->default(0);
            $t->decimal('total_kg', 12, 3)->default(0);
            $t->date('scheduled_date')->nullable()->index();
            $t->string('status', 20)->default(JobStatus::PENDING->value)->index();
            $t->foreignId('trip_stop_id')->nullable()->constrained()->nullOnDelete();
            $t->smallInteger('attempt_no')->default(1);
            $t->foreignId('previous_job_id')->nullable()->constrained('delivery_jobs')->nullOnDelete();
            $t->timestampsTz();
            $t->unique(['invoice_id', 'delivery_type', 'attempt_no']);
        });
        Pg::checkIn('delivery_jobs', 'delivery_type', DeliveryType::values());
        Pg::checkIn('delivery_jobs', 'status', JobStatus::values());
        Pg::check('delivery_jobs', 'delivery_jobs_totals_nonneg', 'total_cartons >= 0 AND total_kg >= 0 AND attempt_no >= 1');
        $open = JobStatus::sqlListOf(JobStatus::open());
        DB::statement("CREATE INDEX delivery_jobs_open_idx ON delivery_jobs (scheduled_date, delivery_type) WHERE status IN ({$open})");

        Schema::create('stop_job_results', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trip_stop_id')->constrained()->cascadeOnDelete();
            $t->foreignId('delivery_job_id')->unique()->constrained()->restrictOnDelete();
            $t->string('result', 10);
            $t->jsonb('accepted_qty_json')->nullable(); // {"<invoice_line_id>": qty}
            $t->jsonb('returned_qty_json')->nullable();
            $t->string('return_reason', 20)->nullable();
            $t->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestampsTz();
        });
        Pg::checkIn('stop_job_results', 'result', StopJobResult::values());
        Pg::checkIn('stop_job_results', 'return_reason', ReturnReason::values(), nullable: true);

        Schema::create('returns', function (Blueprint $t) {
            $t->id();
            $t->foreignId('delivery_job_id')->constrained()->restrictOnDelete();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->decimal('qty', 12, 3);
            $t->string('reason', 20);
            $t->string('photo_path')->nullable();
            $t->string('credit_note_no', 50)->nullable()->index();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestampsTz();
        });
        Pg::checkIn('returns', 'reason', ReturnReason::values());
        Pg::check('returns', 'returns_qty_positive', 'qty > 0');

        Schema::create('cash_collections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trip_stop_id')->constrained()->restrictOnDelete();
            $t->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $t->decimal('amount', 12, 2);
            $t->string('method', 10)->default(PaymentMethod::CASH->value);
            $t->string('reference', 100)->nullable();
            $t->string('idempotency_key', 100)->nullable()->unique();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestampsTz();
        });
        Pg::checkIn('cash_collections', 'method', PaymentMethod::values());
        Pg::check('cash_collections', 'cash_collections_amount_positive', 'amount > 0');

        Schema::create('driver_cash_handovers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trip_id')->unique()->constrained()->restrictOnDelete();
            $t->decimal('expected_amount', 12, 2);
            $t->decimal('received_amount', 12, 2);
            $t->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestampTz('received_at');
            $t->text('note')->nullable();
            $t->timestampsTz();
        });
        DB::statement('ALTER TABLE driver_cash_handovers ADD COLUMN difference numeric(12,2) GENERATED ALWAYS AS (received_amount - expected_amount) STORED');

        Schema::create('invoice_returns', function (Blueprint $t) {
            $t->id();
            $t->foreignId('invoice_id')->unique()->constrained()->restrictOnDelete();
            $t->timestampTz('returned_at');
            $t->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $t->text('note')->nullable();
            $t->timestampsTz();
        });

        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $t->decimal('amount', 12, 2);
            $t->string('method', 10);
            $t->string('reference', 100)->nullable();
            $t->timestampTz('paid_at');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestampsTz();
            $t->softDeletesTz();
        });
        Pg::checkIn('payments', 'method', PaymentMethod::values());
        Pg::check('payments', 'payments_amount_positive', 'amount > 0');
    }

    public function down(): void
    {
        foreach (['payments', 'invoice_returns', 'driver_cash_handovers', 'cash_collections', 'returns', 'stop_job_results', 'delivery_jobs', 'trip_stops', 'trips'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
