<?php

use App\Http\Controllers\Api\V1\AlertController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CustomColumnController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DeliveryBoardController;
use App\Http\Controllers\Api\V1\DeliveryMapController;
use App\Http\Controllers\Api\V1\DriverController;
use App\Http\Controllers\Api\V1\DriverTripController;
use App\Http\Controllers\Api\V1\ExcelMappingController;
use App\Http\Controllers\Api\V1\ExceptionsController;
use App\Http\Controllers\Api\V1\FleetController;
use App\Http\Controllers\Api\V1\HandoverController;
use App\Http\Controllers\Api\V1\HolidayController;
use App\Http\Controllers\Api\V1\InvoiceController;
use App\Http\Controllers\Api\V1\InvoiceReturnController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\ProofFileController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\RolePermissionController;
use App\Http\Controllers\Api\V1\SettingController;
use App\Http\Controllers\Api\V1\TripController;
use App\Http\Controllers\Api\V1\TruckController;
use App\Http\Controllers\Api\V1\UploadBatchController;
use App\Http\Controllers\Api\V1\UserAvatarController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\ZoneController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::prefix('v1')->group(function () {
    // Public auth (rate-limited) --------------------------------------------------
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/driver/login', [AuthController::class, 'driverLogin'])->middleware('throttle:10,1');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
        Route::get('/users/{user}/avatar', [UserAvatarController::class, 'show'])->name('users.avatar');

        // My profile (every signed-in user, for their own account) ----------------
        Route::put('/me', [ProfileController::class, 'update']);
        Route::put('/me/password', [ProfileController::class, 'updatePassword'])->middleware('throttle:10,1');
        Route::post('/me/avatar', [UserAvatarController::class, 'storeOwn']);
        Route::delete('/me/avatar', [UserAvatarController::class, 'destroyOwn']);

        Route::get('/dashboard/summary', [DashboardController::class, 'summary'])
            ->middleware('permission:dashboard.view');

        // Master data -------------------------------------------------------------
        Route::middleware('permission:master.view')->group(function () {
            Route::get('/products', [ProductController::class, 'index']);
            Route::get('/products/{product}', [ProductController::class, 'show']);
            Route::get('/zones/{zone}', [ZoneController::class, 'show']);
            Route::get('/trucks', [TruckController::class, 'index']);
            Route::get('/trucks/{truck}', [TruckController::class, 'show']);
            Route::get('/drivers', [DriverController::class, 'index']);
            Route::get('/drivers/{driver}', [DriverController::class, 'show']);
            Route::get('/holidays', [HolidayController::class, 'index']);
            Route::get('/holidays/{holiday}', [HolidayController::class, 'show']);
        });
        Route::middleware('permission:master.manage')->group(function () {
            Route::post('/products', [ProductController::class, 'store']);
            Route::post('/products/import', [ProductController::class, 'import']);
            Route::put('/products/{product}', [ProductController::class, 'update']);
            Route::patch('/products/{product}', [ProductController::class, 'update']);
            Route::delete('/products/{product}', [ProductController::class, 'destroy']);
            Route::post('/zones', [ZoneController::class, 'store']);
            Route::put('/zones/{zone}', [ZoneController::class, 'update']);
            Route::patch('/zones/{zone}', [ZoneController::class, 'update']);
            Route::delete('/zones/{zone}', [ZoneController::class, 'destroy']);
            Route::post('/trucks', [TruckController::class, 'store']);
            Route::put('/trucks/{truck}', [TruckController::class, 'update']);
            Route::patch('/trucks/{truck}', [TruckController::class, 'update']);
            Route::delete('/trucks/{truck}', [TruckController::class, 'destroy']);
            Route::post('/drivers', [DriverController::class, 'store']);
            Route::put('/drivers/{driver}', [DriverController::class, 'update']);
            Route::patch('/drivers/{driver}', [DriverController::class, 'update']);
            Route::delete('/drivers/{driver}', [DriverController::class, 'destroy']);
            Route::post('/holidays', [HolidayController::class, 'store']);
            Route::put('/holidays/{holiday}', [HolidayController::class, 'update']);
            Route::patch('/holidays/{holiday}', [HolidayController::class, 'update']);
            Route::delete('/holidays/{holiday}', [HolidayController::class, 'destroy']);
        });

        // Zone names feed the filters on the invoice list and delivery board.
        Route::get('/zones', [ZoneController::class, 'index'])
            ->middleware('permission:master.view|invoices.view|trips.view|planning.manage');

        // Customers + addresses ---------------------------------------------------
        Route::middleware('permission:customers.manage|master.view|invoices.view')->group(function () {
            Route::get('/customers', [CustomerController::class, 'index']);
            Route::get('/customers/{customer}', [CustomerController::class, 'show']);
        });
        Route::middleware('permission:customers.manage')->group(function () {
            Route::post('/customers', [CustomerController::class, 'store']);
            Route::put('/customers/{customer}', [CustomerController::class, 'update']);
            Route::patch('/customers/{customer}', [CustomerController::class, 'update']);
            Route::delete('/customers/{customer}', [CustomerController::class, 'destroy']);
            Route::post('/customers/{customer}/addresses', [CustomerController::class, 'storeAddress']);
            Route::put('/customers/{customer}/addresses/{address}', [CustomerController::class, 'updateAddress']);
            Route::patch('/customers/{customer}/addresses/{address}', [CustomerController::class, 'updateAddress']);
            Route::delete('/customers/{customer}/addresses/{address}', [CustomerController::class, 'destroyAddress']);
        });

        // Columns added by an admin ---------------------------------------------------
        Route::get('/custom-columns', [CustomColumnController::class, 'index'])
            ->middleware('permission:settings.manage|customers.manage|master.view|invoices.view');
        Route::middleware('permission:settings.manage')->group(function () {
            Route::post('/custom-columns', [CustomColumnController::class, 'store']);
            Route::put('/column-layouts/{table}', [CustomColumnController::class, 'updateLayout']);
            Route::put('/custom-columns/{customColumn}', [CustomColumnController::class, 'update']);
            Route::delete('/custom-columns/{customColumn}', [CustomColumnController::class, 'destroy']);
        });

        // Excel mappings ------------------------------------------------------------
        Route::middleware('permission:settings.manage|uploads.manage')->group(function () {
            Route::get('/excel-mappings', [ExcelMappingController::class, 'index']);
            Route::get('/excel-mappings/{excelMapping}', [ExcelMappingController::class, 'show']);
        });
        Route::middleware('permission:settings.manage')->group(function () {
            Route::post('/excel-mappings', [ExcelMappingController::class, 'store']);
            Route::put('/excel-mappings/{excelMapping}', [ExcelMappingController::class, 'update']);
            Route::patch('/excel-mappings/{excelMapping}', [ExcelMappingController::class, 'update']);
            Route::delete('/excel-mappings/{excelMapping}', [ExcelMappingController::class, 'destroy']);
        });

        // Excel upload ---------------------------------------------------------------
        Route::middleware('permission:uploads.manage')->group(function () {
            Route::post('/upload-batches', [UploadBatchController::class, 'store'])->middleware('throttle:30,1');
            Route::get('/upload-batches', [UploadBatchController::class, 'index']);
            Route::get('/upload-batches/{uploadBatch}', [UploadBatchController::class, 'show']);
            Route::get('/upload-batches/{uploadBatch}/rows', [UploadBatchController::class, 'rows']);
            Route::get('/upload-batches/{uploadBatch}/errors.xlsx', [UploadBatchController::class, 'errors']);
            Route::post('/upload-batches/{uploadBatch}/confirm', [UploadBatchController::class, 'confirm']);
            Route::post('/upload-batches/{uploadBatch}/cancel', [UploadBatchController::class, 'cancel']);
            Route::post('/upload-batches/{uploadBatch}/fix-suggestions', [UploadBatchController::class, 'fixSuggestions'])->middleware('throttle:10,1');
            Route::post('/upload-batches/{uploadBatch}/fixes', [UploadBatchController::class, 'applyFix']);
            Route::delete('/upload-batches/{uploadBatch}', [UploadBatchController::class, 'destroy']);
        });

        // Invoices ---------------------------------------------------------------------
        Route::middleware('permission:invoices.view')->group(function () {
            Route::get('/invoices', [InvoiceController::class, 'index']);
            Route::get('/invoices/{invoice}', [InvoiceController::class, 'show']);
        });
        Route::put('/invoices/{invoice}/custom-fields', [InvoiceController::class, 'updateCustomFields'])
            ->middleware('permission:uploads.manage');
        Route::post('/invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])
            ->middleware('permission:invoices.cancel');

        // Delivery board -----------------------------------------------------------------
        Route::middleware('permission:planning.manage|trips.view|invoices.view')->group(function () {
            Route::get('/delivery-board', [DeliveryBoardController::class, 'board']);
            Route::get('/delivery-jobs', [DeliveryBoardController::class, 'jobs']);
        });

        // Trips / planning ------------------------------------------------------------------
        Route::middleware('permission:trips.view|planning.manage')->group(function () {
            Route::get('/trips', [TripController::class, 'index']);
            Route::get('/trips/{trip}', [TripController::class, 'show']);
            Route::get('/fleet/summary', [FleetController::class, 'summary']);
            Route::get('/delivery-map', [DeliveryMapController::class, 'index']);
        });
        Route::middleware('permission:planning.manage')->group(function () {
            Route::post('/trips/plan', [TripController::class, 'plan']);
            Route::patch('/trips/{trip}', [TripController::class, 'update']);
            Route::put('/trips/{trip}', [TripController::class, 'update']);
            Route::post('/trips/{trip}/stops/{stop}/move-job', [TripController::class, 'moveJob']);
            Route::post('/trips/{trip}/stops/{stop}/move', [TripController::class, 'moveStop']);
            Route::post('/trips/{trip}/approve', [TripController::class, 'approve']);
            Route::post('/trips/{trip}/cancel', [TripController::class, 'cancel']);
        });
        Route::middleware('permission:warehouse.manage')->group(function () {
            Route::post('/trips/{trip}/picked', [TripController::class, 'picked']);
            Route::post('/trips/{trip}/loaded', [TripController::class, 'loaded']);
        });
        Route::middleware('permission:trips.view|planning.manage|warehouse.manage')->group(function () {
            Route::get('/trips/{trip}/pick-list.pdf', [TripController::class, 'pickList']);
            Route::get('/trips/{trip}/trip-sheet.pdf', [TripController::class, 'tripSheet']);
            Route::get('/trips/{trip}/loading-list.pdf', [TripController::class, 'loadingList']);
        });

        // Driver PWA ------------------------------------------------------------------------
        Route::middleware('permission:driver.app|deliveries.record')->group(function () {
            Route::get('/driver/trips/today', [DriverTripController::class, 'today']);
            Route::get('/driver/trips/{trip}', [DriverTripController::class, 'show']);
            Route::post('/driver/trips/{trip}/start', [DriverTripController::class, 'start']);
            Route::post('/driver/trips/{trip}/location', [DriverTripController::class, 'location'])->middleware('throttle:20,1');
            Route::post('/driver/stops/{stop}/arrive', [DriverTripController::class, 'arrive']);
            Route::post('/driver/stops/{stop}/complete', [DriverTripController::class, 'complete']);
        });

        // Proof-of-delivery files (private disk) ---------------------------------------------------
        Route::middleware('permission:trips.view|invoices.view|driver.app')->group(function () {
            Route::get('/trip-stops/{stop}/signature', [ProofFileController::class, 'signature'])->name('proof.signature');
            Route::get('/trip-stops/{stop}/photos/{index}', [ProofFileController::class, 'photo'])
                ->whereNumber('index')->name('proof.photo');
        });

        // Handover + invoice returns ------------------------------------------------------------
        Route::middleware('permission:handover.manage')->group(function () {
            Route::get('/handovers', [HandoverController::class, 'index']);
            Route::post('/handovers/{trip}/confirm', [HandoverController::class, 'confirm']);
            Route::get('/invoice-returns', [InvoiceReturnController::class, 'index']);
            Route::post('/invoice-returns', [InvoiceReturnController::class, 'store']);
        });

        // Exceptions --------------------------------------------------------------------------------
        Route::middleware('permission:exceptions.manage|trips.view')->group(function () {
            Route::get('/exceptions', [ExceptionsController::class, 'jobs']);
            Route::get('/exceptions/returns', [ExceptionsController::class, 'returns']);
        });

        // Settings / users / alerts / reports ---------------------------------------------------------
        Route::middleware('permission:settings.manage')->group(function () {
            Route::get('/settings', [SettingController::class, 'index']);
            Route::put('/settings', [SettingController::class, 'update']);
        });

        Route::middleware('permission:users.manage')->group(function () {
            Route::get('/users', [UserController::class, 'index']);
            Route::post('/users', [UserController::class, 'store']);
            Route::get('/users/{user}', [UserController::class, 'show']);
            Route::put('/users/{user}', [UserController::class, 'update']);
            Route::patch('/users/{user}', [UserController::class, 'update']);
            Route::delete('/users/{user}', [UserController::class, 'destroy']);
            Route::post('/users/{user}/avatar', [UserAvatarController::class, 'store']);
            Route::delete('/users/{user}/avatar', [UserAvatarController::class, 'destroy']);
        });

        Route::middleware('role:admin')->group(function () {
            Route::get('/role-permissions', [RolePermissionController::class, 'index']);
            Route::put('/role-permissions', [RolePermissionController::class, 'update']);
        });

        Route::middleware('permission:alerts.view|driver.app')->group(function () {
            Route::get('/alerts', [AlertController::class, 'index']);
            Route::post('/alerts/{alert}/resolve', [AlertController::class, 'resolve']);
        });

        Route::get('/reports/summary', [ReportController::class, 'summary'])
            ->middleware('permission:reports.view');
        Route::get('/reports/summary.xlsx', [ReportController::class, 'download'])
            ->middleware('permission:reports.view');
    });
});
