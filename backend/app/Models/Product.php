<?php

namespace App\Models;

use App\Enums\DeliveryType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['item_code', 'name', 'delivery_type', 'unit', 'carton_qty', 'weight_kg', 'volume_carton_equiv', 'active', 'custom_fields', 'created_by'];

    protected function casts(): array
    {
        return [
            'delivery_type' => DeliveryType::class,
            'carton_qty' => 'decimal:3',
            'weight_kg' => 'decimal:3',
            'volume_carton_equiv' => 'decimal:3',
            'active' => 'boolean',
            'custom_fields' => 'array',
        ];
    }

    /**
     * Carton-equivalents and kilograms for a quantity in the given unit.
     *  - unit CTN: qty is already cartons; kg = qty × carton_qty × weight_kg
     *  - otherwise: cartons = qty × volume_carton_equiv (if set) or qty ÷ carton_qty; kg = qty × weight_kg
     *
     * @return array{0: float, 1: float} [cartons, kg]
     */
    public function measure(float $qty, ?string $unit = null): array
    {
        $unit = strtoupper(trim($unit ?: $this->unit));
        $cartonQty = max((float) $this->carton_qty, 0.001);
        $unitKg = (float) $this->weight_kg;

        if (in_array($unit, ['CTN', 'CARTON', 'CASE'], true) && strtoupper($this->unit) !== $unit) {
            return [round($qty, 3), round($qty * $cartonQty * $unitKg, 3)];
        }
        if (in_array($unit, ['CTN', 'CARTON', 'CASE'], true)) {
            // product is itself sold per carton
            return [round($qty, 3), round($qty * $unitKg, 3)];
        }

        $cartons = $this->volume_carton_equiv !== null
            ? $qty * (float) $this->volume_carton_equiv
            : $qty / $cartonQty;

        return [round($cartons, 3), round($qty * $unitKg, 3)];
    }
}
