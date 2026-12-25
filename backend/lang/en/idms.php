<?php

return [
    'load_incompatible' => 'Cannot load :type goods on a :truck truck. Freezer trucks carry Frozen only; Chill trucks carry Chill only (Dry only when allowed by setting).',
    'driver_type_mismatch' => 'Driver :driver is a :driver_type driver and cannot drive a :truck_type truck.',
    'driver_truck_type_conflict' => 'Cannot make this a :type driver: they are the default driver of :plate, a :truck_type truck. Change the default driver of that truck first.',
    'driver_vehicle_type_mismatch' => ':plate is a :truck_type vehicle. Choose a :type vehicle for this :type driver, or change the driver type.',
    'trip_not_editable' => 'Trip is not editable in its current status.',
    'job_not_found' => 'Delivery job not found on this trip.',
    'already_confirmed' => 'This upload batch has already been confirmed.',
];
