<?php

namespace App\Services\Delivery;

use App\Models\Holiday;
use App\Services\Settings\SettingsRepository;
use Carbon\CarbonImmutable;

/**
 * Knows which dates are delivery days: working weekday (default Mon–Sat), not a holiday,
 * and (optionally) one of the customer's allowed weekdays.
 */
class WorkingCalendar
{
    /** @var array<string, true>|null */
    private ?array $holidays = null;

    public function __construct(private readonly SettingsRepository $settings) {}

    public function isWorkingDay(CarbonImmutable $date): bool
    {
        return in_array($date->dayOfWeekIso, $this->settings->workingDays(), true)
            && ! $this->isHoliday($date);
    }

    public function isHoliday(CarbonImmutable $date): bool
    {
        $this->holidays ??= Holiday::query()->pluck('date')
            ->mapWithKeys(fn ($d) => [CarbonImmutable::parse($d)->toDateString() => true])->all();

        return isset($this->holidays[$date->toDateString()]);
    }

    /**
     * First delivery day strictly after $date.
     *
     * @param  list<int>  $allowedWeekdays  customer delivery days (ISO); [] = any working day.
     *                                      Ignored if it contains no working day (avoids an endless search).
     */
    public function nextDeliveryDay(CarbonImmutable $date, array $allowedWeekdays = []): CarbonImmutable
    {
        $allowed = array_values(array_intersect($allowedWeekdays, $this->settings->workingDays()));
        $d = $date->startOfDay();
        for ($i = 0; $i < 366; $i++) {
            $d = $d->addDay();
            if ($this->isWorkingDay($d) && ($allowed === [] || in_array($d->dayOfWeekIso, $allowed, true))) {
                return $d;
            }
        }

        // Fallback: a year of holidays/blocked days — ignore customer days.
        return $allowed === [] ? $date->addDay() : $this->nextDeliveryDay($date);
    }

    public function flush(): void
    {
        $this->holidays = null;
    }
}
