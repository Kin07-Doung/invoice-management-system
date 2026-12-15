<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// IDMS automation: plan trips for upcoming dates (checks hourly; the command itself
// honours the plan_auto_run setting and queues PlanTripsForDate jobs), and raise
// end-of-day alerts for delivered invoices whose signed copy was not returned
// (the command checks the configured alert time internally).
Schedule::command('idms:plan-trips')->hourlyAt(5);
Schedule::command('idms:alert-unreturned')->hourlyAt(10);
