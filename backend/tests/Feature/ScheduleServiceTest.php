<?php

namespace Tests\Feature;

use App\Enums\DeliveryType;
use App\Models\Holiday;
use App\Services\Delivery\ScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesIdmsData;
use Tests\TestCase;

class ScheduleServiceTest extends TestCase
{
    use MakesIdmsData, RefreshDatabase;

    // 2026-12-18 is a Friday, 19 Sat, 20 Sun, 21 Mon, 22 Tue. Cut-off default 15:00.

    public function test_before_cutoff_schedules_next_working_day(): void
    {
        $date = app(ScheduleService::class)->computeDate(
            DeliveryType::NORMAL,
            CarbonImmutable::parse('2026-12-18 10:00:00', 'Asia/Phnom_Penh'),
        );

        $this->assertSame('2026-12-19', $date->toDateString());
    }

    public function test_after_cutoff_schedules_day_after_next_and_skips_sunday(): void
    {
        $date = app(ScheduleService::class)->computeDate(
            DeliveryType::FROZEN,
            CarbonImmutable::parse('2026-12-18 16:00:00', 'Asia/Phnom_Penh'),
        );

        // next working day = Sat 19; at/after cut-off pushes one more: Mon 21 (Sun skipped)
        $this->assertSame('2026-12-21', $date->toDateString());
    }

    public function test_saturday_import_schedules_monday(): void
    {
        $date = app(ScheduleService::class)->computeDate(
            DeliveryType::CHILL,
            CarbonImmutable::parse('2026-12-19 09:00:00', 'Asia/Phnom_Penh'),
        );

        $this->assertSame('2026-12-21', $date->toDateString());
    }

    public function test_holidays_are_skipped(): void
    {
        Holiday::create(['date' => '2026-12-21', 'name' => 'Test holiday']);

        $date = app(ScheduleService::class)->computeDate(
            DeliveryType::NORMAL,
            CarbonImmutable::parse('2026-12-18 16:00:00', 'Asia/Phnom_Penh'),
        );

        $this->assertSame('2026-12-22', $date->toDateString());
    }

    public function test_customer_delivery_days_are_honoured(): void
    {
        [$customer] = $this->makeCustomer($this->makeZone(), ['delivery_days' => [2]]); // Tuesdays only

        $date = app(ScheduleService::class)->computeDate(
            DeliveryType::NORMAL,
            CarbonImmutable::parse('2026-12-18 10:00:00', 'Asia/Phnom_Penh'),
            $customer,
        );

        $this->assertSame('2026-12-22', $date->toDateString());
    }
}
