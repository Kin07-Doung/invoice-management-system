<?php

namespace Database\Seeders;

use App\Enums\DeliveryType;
use App\Enums\PaymentTerms;
use App\Enums\Role;
use App\Enums\TruckType;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\ExcelMapping;
use App\Models\Holiday;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Truck;
use App\Models\User;
use App\Models\Zone;
use App\Services\Settings\SettingsRepository;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Sample master data (brief §11): 5 Phnom Penh zones, F/C/N products, 30 customers,
 * 12 trucks (7 Dry, 3 Frozen, 2 Chill) with 12 drivers of the matching type, demo users per role, holidays, settings, default Excel mapping.
 * Demo passwords are all "password" — local development only, change before production.
 */
class MasterDataSeeder extends Seeder
{
    private int $adminId;

    public function run(): void
    {
        $this->seedSettings();
        $zones = $this->seedZones();
        $this->seedProducts();
        $this->seedCustomers($zones);
        $drivers = $this->seedDrivers();
        $this->seedTrucks($drivers);
        $this->seedOfficeUsers();
        $this->seedHolidays();
        $this->seedExcelMapping();
    }

    private function seedSettings(): void
    {
        foreach (SettingsRepository::DEFAULTS as $key => $value) {
            Setting::updateOrCreate(
                ['key' => $key],
                ['value' => $value, 'description' => SettingsRepository::DESCRIPTIONS[$key] ?? null],
            );
        }
    }

    /** @return array<string, Zone> zone name => model (with centroid in notes for the seeder only) */
    private function seedZones(): array
    {
        $zones = [
            ['BKK1', 1, 11.5465, 104.9210],
            ['Chamkarmon', 2, 11.5550, 104.9282],
            ['Daun Penh', 3, 11.5744, 104.9182],
            ['Toul Kork', 4, 11.5772, 104.9055],
            ['Sen Sok', 5, 11.5852, 104.8730],
        ];

        $models = [];
        foreach ($zones as [$name, $order, $lat, $lng]) {
            $zone = Zone::updateOrCreate(['name' => $name], [
                'route_order' => $order,
                'notes' => "centroid:{$lat},{$lng}",
                'active' => true,
                'created_by' => $this->adminId ?? null,
            ]);
            $models[$name] = $zone;
        }

        return $models;
    }

    private function seedProducts(): void
    {
        $products = [
            // Frozen
            ['FRZ-ICECREAM-TUB', 'Ice Cream Tub 5L', DeliveryType::FROZEN, 'CTN', 4, 9.500],
            ['FRZ-DUMPLING-1KG', 'Frozen Dumplings 1kg', DeliveryType::FROZEN, 'CTN', 12, 8.000],
            ['FRZ-SHRIMP-500G', 'Frozen Shrimp 500g', DeliveryType::FROZEN, 'CTN', 20, 6.500],
            ['FRZ-PORK-BELLY', 'Frozen Pork Belly 1kg', DeliveryType::FROZEN, 'CTN', 10, 11.000],
            // Chill
            ['CHL-KIMCHI-1KG', 'Kimchi 1kg Pack', DeliveryType::CHILL, 'CTN', 12, 12.000],
            ['CHL-MAKGEOLLI', 'Makgeolli 750ml', DeliveryType::CHILL, 'CTN', 12, 9.600],
            ['CHL-FRESH-MILK-1L', 'Fresh Milk 1L', DeliveryType::CHILL, 'CTN', 12, 12.400],
            ['CHL-TOFU-300G', 'Tofu 300g', DeliveryType::CHILL, 'CTN', 24, 7.200],
            ['CHL-YOGURT-DRINK', 'Yogurt Drink 100ml', DeliveryType::CHILL, 'CTN', 40, 6.000],
            // Normal
            ['NRM-RAMEN-BOX', 'Instant Ramen Box (40 pcs)', DeliveryType::NORMAL, 'CTN', 1, 7.500],
            ['NRM-SOY-SAUCE-1L', 'Soy Sauce 1L', DeliveryType::NORMAL, 'CTN', 12, 11.000],
            ['NRM-SNACK-MIX', 'Korean Snack Mix', DeliveryType::NORMAL, 'CTN', 24, 4.800],
            ['NRM-RICE-5KG', 'Korean Rice 5kg', DeliveryType::NORMAL, 'CTN', 4, 20.000],
            ['NRM-CANNED-TUNA', 'Canned Tuna', DeliveryType::NORMAL, 'CTN', 48, 8.600],
            ['NRM-PEPSI-CAN-330', 'Pepsi Can 330ml', DeliveryType::NORMAL, 'CTN', 24, 7.900],
            ['NRM-COFFEE-MIX', 'Coffee Mix Sachets', DeliveryType::NORMAL, 'CTN', 30, 5.400],
            ['NRM-COOKING-OIL-1L', 'Cooking Oil 1L', DeliveryType::NORMAL, 'CTN', 12, 10.800],
        ];

        foreach ($products as [$code, $name, $type, $unit, $cartonQty, $weight]) {
            Product::updateOrCreate(['item_code' => $code], [
                'name' => $name,
                'delivery_type' => $type,
                'unit' => $unit,
                'carton_qty' => $cartonQty,
                'weight_kg' => $weight,
                'volume_carton_equiv' => round($weight / 10, 3),
                'active' => true,
                'created_by' => $this->adminId ?? null,
            ]);
        }
    }

    /** @param array<string, Zone> $zones */
    private function seedCustomers(array $zones): void
    {
        $names = [
            'Seoul Garden Restaurant', 'BKK Mart & Grocery', 'Toul Kork Mini Mart', 'Han River BBQ',
            'Little Seoul Restaurant', 'Aeon Sen Sok Supplier', 'Chamkarmon Fresh Market',
            'Daun Penh Food Hub', 'Noryang Mart', 'Phnom Penh Korean BBQ', 'River Side Grocery',
            'S21 Mart Express', 'Kampong Cham Foods', 'Olympic Market Stall 12', 'Tuol Tum Poung Mart',
            'Sen Sok Superstore', 'Wat Phnom Minimart', 'Central Market Foods', 'Boeung Kak Mart',
            'Orussey Wholesale Foods', 'Kandal Market Grocery', 'Phsar Thmey Foods', 'Stung Meanchey Mart',
            'Mean Chey Superstore', 'Russey Keo Mart', 'Chbar Ampov Foods', 'Kien Svay Grocery',
            'Angk Snuol Distribution', 'Prek Pnov Mart', 'Odongk Palace Foods',
        ];

        $zoneNames = array_keys($zones);
        $windows = [['08:00:00', '17:00:00'], ['09:00:00', '18:00:00'], ['13:00:00', '20:00:00']];

        foreach ($names as $i => $name) {
            $code = 'CUST-'.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT);
            $zoneName = $zoneNames[$i % count($zoneNames)];
            $zone = $zones[$zoneName];
            [$centroidLat, $centroidLng] = array_map('floatval', explode(',', str_replace('centroid:', '', (string) $zone->notes)));
            $lat = round($centroidLat + ((($i * 37) % 10) - 5) * 0.004, 6);
            $lng = round($centroidLng + ((($i * 53) % 10) - 5) * 0.004, 6);
            $isCredit = $i % 3 === 0;
            [$windowStart, $windowEnd] = $windows[$i % 3];

            $customer = Customer::updateOrCreate(['customer_code' => $code], [
                'name' => $name,
                'phone' => '012 3'.str_pad((string) (100 + $i), 3, '0', STR_PAD_LEFT).' '.str_pad((string) (100 + $i), 3, '0', STR_PAD_LEFT),
                'payment_terms' => $isCredit ? PaymentTerms::CREDIT : PaymentTerms::COD,
                'credit_days' => $isCredit ? 30 : 0,
                'credit_limit' => $isCredit ? 5000 : 0,
                'default_receiving_start' => $windowStart,
                'default_receiving_end' => $windowEnd,
                'delivery_days' => $i % 6 === 5 ? [1, 3, 5] : [],
                'active' => true,
                'created_by' => $this->adminId ?? null,
            ]);

            $customer->addresses()->updateOrCreate(['address_code' => $code.'-MAIN'], [
                'branch_name' => 'Main branch',
                'address_text' => 'House '.($i + 1).', Street '.(100 + $i).', '.$zoneName.', Phnom Penh',
                'lat' => $lat,
                'lng' => $lng,
                'zone_id' => $zone->id,
                'receiving_start' => $windowStart,
                'receiving_end' => $windowEnd,
                'is_default' => true,
                'created_by' => $this->adminId ?? null,
            ]);

            if ($i < 5) {
                $customer->addresses()->updateOrCreate(['address_code' => $code.'-BR1'], [
                    'branch_name' => 'Branch 1',
                    'address_text' => 'Branch 1, Street '.(200 + $i).", {$zoneName}, Phnom Penh",
                    'lat' => round($lat + 0.01, 6),
                    'lng' => round($lng + 0.01, 6),
                    'zone_id' => $zone->id,
                    'receiving_start' => $windowStart,
                    'receiving_end' => $windowEnd,
                    'is_default' => false,
                    'created_by' => $this->adminId ?? null,
                ]);
            }
        }
    }

    /**
     * Fleet: 7 Dry (NORMAL), 3 Frozen (FREEZER), 2 Chill (CHILL) trucks, one driver of the same type each.
     *
     * @return list<array{0: string, 1: TruckType, 2: int, 3: int, 4: int, 5: string}> plate, type, cartons, kg, max stops, driver name
     */
    private function fleet(): array
    {
        return [
            ['2C-3001', TruckType::NORMAL, 1200, 8000, 20, 'Meas Sokha'],
            ['2C-3002', TruckType::NORMAL, 1100, 7500, 20, 'Ly Chantha'],
            ['2C-3003', TruckType::NORMAL, 1200, 8000, 20, 'Keo Sambath'],
            ['2C-3004', TruckType::NORMAL, 1000, 7000, 20, 'Phan Vibol'],
            ['2C-3005', TruckType::NORMAL, 1000, 7000, 20, 'Nhem Rithy'],
            ['2C-3006', TruckType::NORMAL, 900, 6500, 18, 'Yim Sophal'],
            ['2C-3007', TruckType::NORMAL, 900, 6500, 18, 'Chan Bunthoeun'],
            ['2A-1001', TruckType::FREEZER, 500, 3000, 15, 'Sok Dara'],
            ['2A-1002', TruckType::FREEZER, 450, 2800, 15, 'Heng Piseth'],
            ['2A-1003', TruckType::FREEZER, 450, 2800, 15, 'Seng Kosal'],
            ['2B-2001', TruckType::CHILL, 800, 6000, 18, 'Chea Vannak'],
            ['2B-2002', TruckType::CHILL, 700, 5500, 18, 'Ouk Ratha'],
        ];
    }

    /** @return array<string, Driver> drivers keyed by name */
    private function seedDrivers(): array
    {
        $drivers = [];

        foreach ($this->fleet() as $i => [, $type, , , , $name]) {
            $user = User::updateOrCreate(['email' => 'driver'.($i + 1).'@ckb.local'], [
                'name' => $name,
                'phone' => '012 000 '.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT),
                'password' => Hash::make('password'),
                'active' => true,
            ]);
            if (! $user->hasRole(Role::DRIVER->value)) {
                $user->assignRole(Role::DRIVER->value);
            }

            $drivers[$name] = Driver::updateOrCreate(['user_id' => $user->id], [
                'name' => $name,
                'phone' => $user->phone,
                'driver_type' => $type,
                'telegram_chat_id' => null,
                'active' => true,
                'created_by' => $this->adminId ?? null,
            ]);
        }

        return $drivers;
    }

    /** @param array<string, Driver> $drivers */
    private function seedTrucks(array $drivers): void
    {
        foreach ($this->fleet() as [$plate, $type, $cartons, $kg, $maxStops, $driverName]) {
            Truck::updateOrCreate(['plate_no' => $plate], [
                'truck_type' => $type,
                'capacity_cartons' => $cartons,
                'capacity_kg' => $kg,
                'max_stops' => $maxStops,
                'default_driver_id' => $drivers[$driverName]->id,
                'active' => true,
                'created_by' => $this->adminId ?? null,
            ]);
        }
    }

    private function seedOfficeUsers(): void
    {
        $users = [
            ['admin', 'CKB Admin', Role::ADMIN],
            ['sales', 'CKB Sales', Role::SALES],
            ['dispatcher', 'CKB Dispatcher', Role::DISPATCHER],
            ['warehouse', 'CKB Warehouse', Role::WAREHOUSE],
            ['accounting', 'CKB Accounting', Role::ACCOUNTING],
            ['management', 'CKB Management', Role::MANAGEMENT],
        ];

        foreach ($users as $idx => [$local, $name, $role]) {
            $user = User::updateOrCreate(['email' => $local.'@ckb.local'], [
                'name' => $name,
                'phone' => '015 000 00'.($idx + 1),
                'password' => Hash::make('password'),
                'active' => true,
            ]);
            if (! $user->hasRole($role->value)) {
                $user->assignRole($role->value);
            }
            if ($role === Role::ADMIN) {
                $this->adminId = $user->id;
            }
        }
    }

    private function seedHolidays(): void
    {
        $holidays = [
            ['2026-01-01', 'New Year Day'],
            ['2026-04-14', 'Khmer New Year (1)'],
            ['2026-04-15', 'Khmer New Year (2)'],
            ['2026-04-16', 'Khmer New Year (3)'],
            ['2026-05-01', 'Labour Day'],
            ['2026-10-13', 'Pchum Ben (1) — sample date, verify annually'],
            ['2026-11-09', 'Independence Day'],
            ['2026-12-25', 'Christmas Day (sample)'],
        ];

        foreach ($holidays as [$date, $name]) {
            Holiday::updateOrCreate(['date' => $date], [
                'name' => $name,
                'created_by' => $this->adminId ?? null,
            ]);
        }
    }

    private function seedExcelMapping(): void
    {
        ExcelMapping::updateOrCreate(['name' => 'Default line layout'], [
            'layout' => 'LINE',
            'sheet_name' => null,
            'header_row' => 1,
            'mapping' => [
                'invoice_no' => 'Invoice No',
                'invoice_date' => 'Invoice Date',
                'customer_code' => 'Customer Code',
                'item_code' => 'Item Code',
                'qty' => 'Qty',
                'amount' => 'Amount',
                'unit' => 'Unit',
                'payment_terms' => 'Payment Terms',
                'address_code' => 'Branch Code',
                'remarks' => 'Remarks',
            ],
            'date_format' => 'Y-m-d',
            'is_default' => true,
            'created_by' => $this->adminId ?? null,
        ]);
    }
}
