# CKB IDMS — Backend (Laravel API)

Laravel 13 / PHP 8.3 REST API under `/api/v1` for the Invoice Delivery Management System.
See the repository root [`README.md`](../README.md) for full setup, deployment, and troubleshooting.

## Quick start

```powershell
Copy-Item .env.example .env   # set DB_* for PostgreSQL (invoice_management_system)
composer install
php artisan key:generate
php artisan migrate:fresh --seed
php artisan storage:link
php artisan serve             # http://127.0.0.1:8000
php artisan queue:work database --tries=3
php artisan schedule:work
```

## Tests

```powershell
# Requires PostgreSQL database invoice_management_system_test (UTF8)
php artisan test
```

Feature tests cover Excel upload validation/parsing, invoice classification & F/C/N splitting,
scheduling/cut-off/working-calendar rules, trip planning (capacity, compatibility, sequencing),
failed-job rescheduling, and driver trip access scoping.

## Useful commands

- `php artisan idms:plan-trips --date=YYYY-MM-DD [--type=F|C|N]`
- `php artisan idms:alert-unreturned`
- `php artisan idms:make-sample-excel [path]`
- `php artisan route:list --path=api/v1`

## Notes

- Auth: Sanctum SPA cookies for the office UI; Sanctum token (abilities `driver.app`,
  `deliveries.record`, `trips.view`) for the driver PWA via `POST /api/v1/driver/login`.
- Authorization: spatie/laravel-permission roles/permissions (`admin` bypasses via `Gate::before`).
- All domain rules (temperature compatibility, cut-offs, working days/holidays, capacity,
  status history) live in `app/Services/...`; never create tables manually — use migrations.
