# CKB IDMS — Invoice Delivery Management System

Invoice delivery management for Camko Brothers Co., Ltd (CKB), Cambodia: food import/distribution
companies replace paper-based invoice delivery with a tracked flow

**Excel upload → validation → split F/C/N jobs → schedule → trip planning → dispatcher approval →
pick/trip sheets → driver POD → invoice/cash return → close.**

- **Backend:** Laravel 13 / PHP 8.3 API (`/api/v1`), PostgreSQL, Sanctum, spatie/laravel-permission,
  maatwebsite/excel, queues/scheduler, dompdf PDFs, Telegram alerts.
- **Frontend:** React 19 + Vite + TypeScript + Tailwind v4 SPA (office) and a driver PWA at `/driver`.
- Business timezone `Asia/Phnom_Penh`, currency USD, work week Mon–Sat by default.
- Full design: [`docs/IDMS-DESIGN.md`](docs/IDMS-DESIGN.md). User guide per role: [`docs/USER-GUIDE.md`](docs/USER-GUIDE.md). Sample upload:
  [`docs/sample-invoice-upload.xlsx`](docs/sample-invoice-upload.xlsx).

## Repository layout

```
backend/    Laravel API (app/, routes/api.php, database/, tests/)
frontend/   React SPA + driver PWA (src/pages/office, src/pages/driver)
docs/       Design document + sample invoice workbook
scripts/    Local Windows helper scripts (PostgreSQL password/DB setup)
```

## Prerequisites (Windows local dev)

- PHP 8.3 with extensions: `pdo_pgsql`, `pgsql`, `zip`, `gd`, `fileinfo`, `intl`, `mbstring`,
  `openssl`, `curl` (all ship with XAMPP's PHP).
- Composer 2.x, Node 22 + npm.
- PostgreSQL 16+ running locally. Create the databases **before** migrating (Laravel migrations
  create the tables — never create/edit tables manually in pgAdmin):

```powershell
& "C:\Program Files\PostgreSQL\18\bin\psql.exe" -U postgres -c "CREATE DATABASE invoice_management_system;"
& "C:\Program Files\PostgreSQL\18\bin\psql.exe" -U postgres -c "CREATE DATABASE invoice_management_system_test WITH ENCODING 'UTF8' TEMPLATE template0;"
```

If the PostgreSQL password was forgotten, an admin PowerShell can reset it and write the new value
into `backend\.env`:

```powershell
.\scripts\reset-postgres-password.ps1
```

> Windows PowerShell 5.1 does not support `&&`. Chain commands with
> `cmd1; if ($?) { cmd2 }`, run them in `cmd`, or use PowerShell 7.

## Backend setup

```powershell
cd backend
Copy-Item .env.example .env        # then edit DB_PASSWORD etc. in .env (never commit .env)
composer install
php artisan key:generate
php artisan migrate:fresh --seed  # WARNING: drops local data; seeds demo master data + users
php artisan storage:link
php artisan serve                  # http://127.0.0.1:8000
```

Key `.env` values: `DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT=5432`,
`DB_DATABASE=invoice_management_system`, `DB_USERNAME`, `DB_PASSWORD`,
`APP_URL=http://127.0.0.1:8000`, `FRONTEND_URL=http://localhost:5173`,
`SESSION_DOMAIN=null`, `SANCTUM_STATEFUL_DOMAINS=localhost:5173,127.0.0.1:5173,*:5173`
(local dev only: lets office login work from the PC's network address too),
`QUEUE_CONNECTION=deferred` (uploads are processed by the web server, no worker needed; use `database` plus a
queue worker in production), `CACHE_STORE=database`, `SESSION_DRIVER=database`.

Run background jobs and the scheduler in separate terminals:

```powershell
php artisan queue:work database --tries=3     # only if QUEUE_CONNECTION=database: parse uploads, process invoices, plan trips, Telegram
php artisan schedule:work                     # hourly trip planning + unreturned-invoice alerts
```

Seeded demo users (local development only — **change/disable before production**), all with
password `password`: `admin@ckb.local`, `sales@ckb.local`, `dispatcher@ckb.local`,
`warehouse@ckb.local`, `accounting@ckb.local`, `management@ckb.local`, `driver1@ckb.local` …
`driver12@ckb.local` (7 Dry, 3 Frozen, 2 Chill drivers, one per truck).

## Frontend setup

```powershell
cd frontend
npm install
npm run dev     # http://localhost:5173  (Vite proxies /api, /sanctum, /storage to Laravel :8000)
```

- Office app: `/app/...` (login at `/login`, Sanctum cookie session).
- Driver PWA: `/driver` (phone/email + password → Sanctum token, installable, `start_url=/driver`).
- Set `VITE_API_URL` only if the API is not served via the dev proxy (production same-origin build
  leaves it empty).

Build and test on Windows PowerShell 5.1 (the `build` script uses `&&`):

```powershell
npx tsc -b; if ($?) { npx vite build }   # production build -> dist/
npm test                                 # Vitest (jsdom) smoke/unit tests
npx oxlint src vite.config.ts vitest.config.ts
```

## End-to-end flow to try locally

1. Log in as a user with `uploads.manage` (e.g. `sales@ckb.local` or admin).
2. **Excel Upload:** upload `docs/sample-invoice-upload.xlsx`, wait for validation, review rows
   (download error rows if needed), then **Confirm import**.
3. **Delivery Board:** see F/C/N jobs scheduled for the configured cut-off rules.
4. **Trip Planning:** pick a date/lane and run planning; review unassigned jobs.
5. **Trips:** assign truck/driver if needed, **Approve**, print trip/pick/loading sheets (PDF).
6. Warehouse marks **picked → loaded**; open `/driver` as the assigned driver, start the trip
   (temperature for F/C), arrive at stops, complete each stop (per-line accepted/returned,
   COD cash, photos, signature photo, GPS).
7. **Handovers:** confirm received cash per trip; record signed-invoice returns as copies come back.
8. Failed stops auto-reschedule to the next working day (attempt +1, alert at ≥3 failures);
   see **Returns & Exceptions** and **Alerts**.

## Telegram alerts

1. Create a bot with @BotFather and copy its token.
2. In the office app: **Settings → Telegram bot token** (stored encrypted, shown masked),
   enable **Send alerts to Telegram**, save.
3. Add Telegram chat IDs on users (alert recipients), drivers, and customers where needed.
   Messages are queued (`SendTelegramMessage` job) and also stored as in-app alerts.

## Artisan commands

| Command | Purpose |
| --- | --- |
| `php artisan idms:plan-trips --date=YYYY-MM-DD --type=F` | Run the trip planner for a date/lane |
| `php artisan idms:alert-unreturned` | Raise alerts for signed invoices not returned by the configured time (used by the scheduler) |
| `php artisan idms:make-sample-excel [path]` | Regenerate the sample invoice workbook |

## Tests

```powershell
cd backend
php artisan test        # Pest/PHPUnit feature tests against invoice_management_system_test (PostgreSQL)
```

Backend coverage includes classification/splitting, scheduling rules, trip planning, failed-job
rescheduling, Excel upload validation, and driver access scoping. Frontend Vitest/smoke tests run
with `npm test` in `frontend/`.

## Production / VPS deployment (sketch)

1. Provision PHP 8.3-FPM + extensions, PostgreSQL 16+, Composer, Node 22, Nginx with HTTPS
   (HTTPS is required for driver GPS and PWA install).
2. Backend: `composer install --no-dev`, set production `.env` (`APP_ENV=production`, real
   `APP_URL`/`FRONTEND_URL`/`SANCTUM_STATEFUL_DOMAINS`, strong `DB_PASSWORD`), then
   `php artisan migrate --force`, `php artisan storage:link`, `php artisan config:cache`.
3. Run a queue worker under systemd/Supervisor (`php artisan queue:work database`) and a cron entry
   `* * * * * php artisan schedule:run` (or `schedule:work` under Supervisor).
4. Frontend: `npm ci && npm run build`, serve `frontend/dist` from Nginx (SPA fallback to
   `index.html`); proxy `/api` and `/sanctum` to the backend or use the same origin via PHP-FPM.
5. Seed production master data via the admin UI, **change all demo passwords**, back up PostgreSQL
   and `storage/app` regularly.

## Troubleshooting

- **`could not find driver` (pdo_pgsql):** uncomment `extension=pdo_pgsql` / `extension=pgsql` in
  `php.ini` and restart PHP/`php artisan serve`.
- **`password authentication failed for user "postgres"`:** fix `DB_PASSWORD` in `backend/.env`
  (or run `scripts\reset-postgres-password.ps1` from an admin PowerShell).
- **`database "..." does not exist`:** create it with psql as shown above, then re-run migrations.
- **`&&` is not a valid statement separator (PowerShell 5.1):** use PowerShell 7, `cmd`, or
  `cmd1; if ($?) { cmd2 }`.
- **Uploads stuck in PARSING:** the queue worker is not running (`php artisan queue:work database`).
- **Driver login works but no trips:** trips must be approved/loading for *today*, and the login
  user must be linked to a driver record (`master data → Drivers`).
- **Proof photo/signature not showing:** they are served by the API (`/api/v1/trip-stops/{id}/...`) from the private disk to signed-in users only; check the user has trip or invoice view rights.

## Phase 1 notes / limitations

- The LINE Excel layout is active; HEADER layout mappings can be stored but are not processed yet.
- Reports screen is the Phase-1 KPI summary; full scheduled reports/Excel exports come later.
- Driver signature is drawn on the phone screen (signature pad); photos are compressed on the phone to
  ≤ 300 KB; stop actions are queued offline (IndexedDB) and synced with idempotency keys. GPS uses the
  browser geolocation API and customer coordinates are opened in Google Maps (no Maps API key needed).
- Business defaults (cut-offs 15:00 per lane, Normal-on-Chill disallowed, max 20 stops/trip,
  zone order + nearest-neighbour, unreturned alert 18:00) are configurable in **Settings**.
