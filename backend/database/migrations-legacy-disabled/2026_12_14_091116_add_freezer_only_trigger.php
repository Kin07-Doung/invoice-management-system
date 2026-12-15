<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Function to enforce freezer-only rule
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION enforce_freezer_only_rule()
            RETURNS TRIGGER AS $$
            BEGIN
                IF TG_OP = 'INSERT' OR TG_OP = 'UPDATE' THEN
                    IF NEW.trip_stop_id IS NOT NULL THEN
                        DECLARE trip_type CHAR(1);
                        SELECT delivery_type INTO trip_type
                        FROM trips t
                        JOIN trip_stops ts ON ts.trip_id = t.id
                        WHERE ts.id = NEW.trip_stop_id;
                        
                        IF trip_type = 'F' THEN
                            DECLARE job_type CHAR(1);
                            SELECT delivery_type INTO job_type
                            FROM delivery_jobs
                            WHERE id = NEW.delivery_job_id;
                            
                            IF job_type != 'F' THEN
                                RAISE EXCEPTION 'Freezer truck can only carry Frozen (F) goods. Job type: %', job_type;
                            END IF;
                        END IF;
                    END IF;
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
        SQL);

        // Trigger on stop_job_results
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS trigger_freezer_only ON stop_job_results;
            CREATE TRIGGER trigger_freezer_only
            BEFORE INSERT OR UPDATE ON stop_job_results
            FOR EACH ROW EXECUTE FUNCTION enforce_freezer_only_rule();
        SQL);

        // Trigger on delivery_jobs when trip_stop_id is set
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS trigger_freezer_only_dj ON delivery_jobs;
            CREATE TRIGGER trigger_freezer_only_dj
            BEFORE UPDATE OF trip_stop_id ON delivery_jobs
            FOR EACH ROW EXECUTE FUNCTION enforce_freezer_only_rule();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS trigger_freezer_only ON stop_job_results;');
        DB::unprepared('DROP TRIGGER IF EXISTS trigger_freezer_only_dj ON delivery_jobs;');
        DB::unprepared('DROP FUNCTION IF EXISTS enforce_freezer_only_rule();');
    }
};
