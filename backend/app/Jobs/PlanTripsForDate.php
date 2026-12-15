<?php

namespace App\Jobs;

use App\Enums\DeliveryType;
use App\Services\Delivery\TripPlanningService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Plans trips for one delivery date (and optionally one delivery type). */
class PlanTripsForDate implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(public string $date, public ?string $type = null) {}

    public function handle(TripPlanningService $planner): void
    {
        $planner->planForDate($this->date, $this->type ? DeliveryType::from($this->type) : null);
    }
}
