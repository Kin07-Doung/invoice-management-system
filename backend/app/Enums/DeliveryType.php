<?php

namespace App\Enums;

use App\Enums\Concerns\EnumValues;

/** Temperature class of a product / delivery job. */
enum DeliveryType: string
{
    use EnumValues;

    case FROZEN = 'F';
    case CHILL = 'C';
    case NORMAL = 'N';

    public function label(): string
    {
        return match ($this) {
            self::FROZEN => 'Frozen',
            self::CHILL => 'Chill',
            self::NORMAL => 'Normal',
        };
    }

    /** Warehouse storage zone used for pick lists. */
    public function storageZone(): string
    {
        return match ($this) {
            self::FROZEN => 'freezer',
            self::CHILL => 'chill',
            self::NORMAL => 'dry',
        };
    }

    /** The truck type that primarily carries this class. */
    public function primaryTruckType(): TruckType
    {
        return match ($this) {
            self::FROZEN => TruckType::FREEZER,
            self::CHILL => TruckType::CHILL,
            self::NORMAL => TruckType::NORMAL,
        };
    }

    public static function fromStorageZone(string $zone): ?self
    {
        foreach (self::cases() as $c) {
            if ($c->storageZone() === $zone) {
                return $c;
            }
        }

        return null;
    }
}
