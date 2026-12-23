<?php

namespace App\Services\Delivery;

use App\Enums\DeliveryType;
use App\Enums\TruckType;
use App\Exceptions\BusinessRuleException;
use App\Services\Settings\SettingsRepository;

/**
 * Loading-compatibility rule (brief §4.2). Mirrors the PostgreSQL function idms_is_load_compatible().
 *
 *   F only on FREEZER, FREEZER only carries F (absolute, not configurable)
 *   C only on CHILL
 *   N (Dry) on NORMAL (Dry), or on CHILL when allow_normal_on_chill = true
 */
class LoadingCompatibility
{
    public function __construct(private readonly SettingsRepository $settings) {}

    public function canLoad(DeliveryType $job, TruckType $truck): bool
    {
        return match ($truck) {
            TruckType::FREEZER => $job === DeliveryType::FROZEN,
            TruckType::CHILL => $job === DeliveryType::CHILL
                || ($job === DeliveryType::NORMAL && $this->settings->allowNormalOnChill()),
            TruckType::NORMAL => $job === DeliveryType::NORMAL,
        };
    }

    public function assertCanLoad(DeliveryType $job, TruckType $truck, string $context = ''): void
    {
        if (! $this->canLoad($job, $truck)) {
            throw new BusinessRuleException(
                __('idms.load_incompatible', ['type' => $job->label(), 'truck' => $truck->label()]).($context ? " ({$context})" : ''),
                'LOAD_INCOMPATIBLE',
            );
        }
    }

    /** Truck types that may carry a delivery type, in preference order. @return list<TruckType> */
    public function truckTypesFor(DeliveryType $type): array
    {
        $types = [$type->primaryTruckType()];
        if ($type === DeliveryType::NORMAL && $this->settings->allowNormalOnChill()) {
            $types[] = TruckType::CHILL; // overflow only, after Normal trucks
        }

        return $types;
    }
}
