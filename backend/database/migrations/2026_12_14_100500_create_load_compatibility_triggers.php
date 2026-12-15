<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Final safety net for the loading-compatibility rule (brief §4.2).
 *
 *   Job type \ Truck   FREEZER  CHILL                    NORMAL
 *   F                  yes      no                       no
 *   C                  no       yes                      no
 *   N                  no       allow_normal_on_chill    yes
 *
 * The FREEZER <-> F rule is absolute and cannot be relaxed by any setting.
 * The application enforces the same rule earlier (LoadingCompatibility); this trigger makes it impossible
 * to bypass with raw SQL or a bug.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION idms_is_load_compatible(job_type char, truck_type varchar)
RETURNS boolean LANGUAGE plpgsql STABLE AS $$
DECLARE
    allow_n_on_c boolean;
BEGIN
    IF truck_type = 'FREEZER' THEN RETURN job_type = 'F'; END IF;
    IF job_type = 'F' THEN RETURN false; END IF;               -- frozen only on freezer
    IF truck_type = 'CHILL' THEN
        IF job_type = 'C' THEN RETURN true; END IF;
        SELECT COALESCE((value #>> '{}')::boolean, false) INTO allow_n_on_c
          FROM settings WHERE key = 'allow_normal_on_chill';
        RETURN job_type = 'N' AND COALESCE(allow_n_on_c, false);
    END IF;
    IF truck_type = 'NORMAL' THEN RETURN job_type = 'N'; END IF;
    RETURN false;
END $$;

-- delivery_jobs: check when a job is attached to (or moved to) a stop.
CREATE OR REPLACE FUNCTION idms_check_job_load_compat() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE
    v_truck_type varchar;
    v_plate varchar;
BEGIN
    IF NEW.trip_stop_id IS NULL THEN RETURN NEW; END IF;
    SELECT tr.truck_type, tr.plate_no INTO v_truck_type, v_plate
      FROM trip_stops s JOIN trips t ON t.id = s.trip_id JOIN trucks tr ON tr.id = t.truck_id
     WHERE s.id = NEW.trip_stop_id;
    IF v_truck_type IS NOT NULL AND NOT idms_is_load_compatible(NEW.delivery_type, v_truck_type) THEN
        RAISE EXCEPTION 'IDMS_LOAD_COMPAT: % job % cannot be loaded on % truck %',
            NEW.delivery_type, NEW.id, v_truck_type, v_plate USING ERRCODE = 'check_violation';
    END IF;
    RETURN NEW;
END $$;

CREATE TRIGGER delivery_jobs_load_compat
BEFORE INSERT OR UPDATE OF trip_stop_id, delivery_type ON delivery_jobs
FOR EACH ROW EXECUTE FUNCTION idms_check_job_load_compat();

-- trips: changing the truck must keep every attached job compatible.
CREATE OR REPLACE FUNCTION idms_check_trip_truck_compat() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE
    v_truck_type varchar;
    v_bad integer;
BEGIN
    SELECT truck_type INTO v_truck_type FROM trucks WHERE id = NEW.truck_id;
    IF NOT idms_is_load_compatible(NEW.delivery_type, v_truck_type) THEN
        RAISE EXCEPTION 'IDMS_LOAD_COMPAT: % trip cannot use % truck', NEW.delivery_type, v_truck_type
            USING ERRCODE = 'check_violation';
    END IF;
    IF TG_OP = 'UPDATE' THEN
        SELECT count(*) INTO v_bad
          FROM delivery_jobs j JOIN trip_stops s ON s.id = j.trip_stop_id
         WHERE s.trip_id = NEW.id AND NOT idms_is_load_compatible(j.delivery_type, v_truck_type);
        IF v_bad > 0 THEN
            RAISE EXCEPTION 'IDMS_LOAD_COMPAT: % job(s) on trip % are not compatible with % truck',
                v_bad, NEW.trip_no, v_truck_type USING ERRCODE = 'check_violation';
        END IF;
    END IF;
    RETURN NEW;
END $$;

CREATE TRIGGER trips_truck_compat
BEFORE INSERT OR UPDATE OF truck_id, delivery_type ON trips
FOR EACH ROW EXECUTE FUNCTION idms_check_trip_truck_compat();

-- trucks: changing a truck's type must not break trips already using it.
CREATE OR REPLACE FUNCTION idms_check_truck_type_change() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE v_bad integer;
BEGIN
    IF NEW.truck_type = OLD.truck_type THEN RETURN NEW; END IF;
    SELECT count(*) INTO v_bad
      FROM trips t JOIN trip_stops s ON s.trip_id = t.id JOIN delivery_jobs j ON j.trip_stop_id = s.id
     WHERE t.truck_id = NEW.id AND t.status NOT IN ('CLOSED','CANCELLED')
       AND NOT idms_is_load_compatible(j.delivery_type, NEW.truck_type);
    IF v_bad > 0 THEN
        RAISE EXCEPTION 'IDMS_LOAD_COMPAT: truck % has open trips with incompatible jobs', NEW.plate_no
            USING ERRCODE = 'check_violation';
    END IF;
    RETURN NEW;
END $$;

CREATE TRIGGER trucks_type_compat
BEFORE UPDATE OF truck_type ON trucks
FOR EACH ROW EXECUTE FUNCTION idms_check_truck_type_change();

-- stop_job_results: recording a result re-checks the job against the stop's truck.
CREATE OR REPLACE FUNCTION idms_check_result_compat() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE
    v_job_type char;
    v_truck_type varchar;
BEGIN
    SELECT delivery_type INTO v_job_type FROM delivery_jobs WHERE id = NEW.delivery_job_id;
    SELECT tr.truck_type INTO v_truck_type
      FROM trip_stops s JOIN trips t ON t.id = s.trip_id JOIN trucks tr ON tr.id = t.truck_id
     WHERE s.id = NEW.trip_stop_id;
    IF NOT idms_is_load_compatible(v_job_type, v_truck_type) THEN
        RAISE EXCEPTION 'IDMS_LOAD_COMPAT: % job % was on an incompatible % truck',
            v_job_type, NEW.delivery_job_id, v_truck_type USING ERRCODE = 'check_violation';
    END IF;
    RETURN NEW;
END $$;

CREATE TRIGGER stop_job_results_compat
BEFORE INSERT ON stop_job_results
FOR EACH ROW EXECUTE FUNCTION idms_check_result_compat();
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS stop_job_results_compat ON stop_job_results;
DROP TRIGGER IF EXISTS trucks_type_compat ON trucks;
DROP TRIGGER IF EXISTS trips_truck_compat ON trips;
DROP TRIGGER IF EXISTS delivery_jobs_load_compat ON delivery_jobs;
DROP FUNCTION IF EXISTS idms_check_result_compat();
DROP FUNCTION IF EXISTS idms_check_truck_type_change();
DROP FUNCTION IF EXISTS idms_check_trip_truck_compat();
DROP FUNCTION IF EXISTS idms_check_job_load_compat();
DROP FUNCTION IF EXISTS idms_is_load_compatible(char, varchar);
SQL);
    }
};
