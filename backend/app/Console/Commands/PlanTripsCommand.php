<?php

namespace App\Console\Commands;

use App\Enums\DeliveryType;
use App\Enums\JobStatus;
use App\Jobs\PlanTripsForDate;
use App\Models\DeliveryJob;
use App\Services\Settings\SettingsRepository;
use App\Support\BusinessTime;
use Illuminate\Console\Command;

/**
 * Plans trips for upcoming delivery dates. Run hourly by the scheduler;
 * the actual planning runs in queued PlanTripsForDate jobs.
 */
class PlanTripsCommand extends Command
{
    protected $signature = 'idms:plan-trips {--date=} {--type=}';

    protected $description = 'Queue trip planning for dates with scheduled (unassigned) delivery jobs';

    public function handle(SettingsRepository $settings): int
    {
        $date = $this->option('date');
        $type = $this->option('type');

        if ($type !== null && DeliveryType::tryFrom($type) === null) {
            $this->error('--type must be F, C or N.');

            return self::FAILURE;
        }

        if ($date === null && ! $settings->get('plan_auto_run', true)) {
            $this->info('plan_auto_run is disabled — skipping (use --date=YYYY-MM-DD to force).');

            return self::SUCCESS;
        }

        $dates = $date ? [$date] : DeliveryJob::query()
            ->whereBetween('scheduled_date', [
                BusinessTime::today()->subDays(3)->toDateString(),
                BusinessTime::today()->addDays(7)->toDateString(),
            ])
            ->whereIn('status', array_map(fn (JobStatus $s) => $s->value, JobStatus::plannable()))
            ->distinct()
            ->orderBy('scheduled_date')
            ->pluck('scheduled_date')
            ->map(fn ($d) => BusinessTime::date($d)->toDateString())
            ->unique()
            ->values()
            ->all();

        foreach ($dates as $d) {
            PlanTripsForDate::dispatch($d, $type);
            $this->info("Queued trip planning for {$d}".($type ? " type {$type}" : '').'.');
        }

        if ($dates === []) {
            $this->info('No dates with plannable jobs.');
        }

        return self::SUCCESS;
    }
}
