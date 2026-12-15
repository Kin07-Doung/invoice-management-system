# IDMS — Design Package (for approval before Phase 1 build)

Camko Brothers Co., Ltd (CKB) · Invoice Delivery Management System
Stack: Laravel 13 / PHP 8.3 REST API (`/api/v1`) · PostgreSQL 16 (`invoice_management_system`) ·
React + Vite + TS + Tailwind SPA · Sanctum · spatie/laravel-permission · maatwebsite/excel ·
dompdf · Telegram Bot · PWA driver app · TZ `Asia/Phnom_Penh` (stored UTC `timestamptz`) · USD

---

## 1. Audit of existing code (found at `C:\projects\invoice-delivery-system\backend`, 14 Dec 2026)

| Area | State |
|---|---|
| Packages | ✅ Laravel 13.17, Sanctum 4, spatie/permission 8.6, maatwebsite/excel 4, dompdf 3.1, Scramble 0.13 (OpenAPI) |
| Enums (15) | ✅ DeliveryType, TruckType, Invoice/Job/Trip/Stop statuses, PaymentTerms/Method, ReturnReason, Upload/Batch/Row statuses, Role, Permission, ExcelLayout |
| Models (26) | ✅ All brief §5 entities (+ `ExcelMapping`, `IdempotencyKey` for Phase 2) |
| Services | ⚠️ Partial: `ClassifyAndSplitService`, `ScheduleService` + `WorkingCalendar`, `LoadingCompatibility`, `InvoiceStatusResolver`, `AlertService`/`TelegramClient`, `SettingsRepository` exist. **Missing: `TripPlanningService`, `RescheduleService`, upload parse/validate + confirm-import services** |
| Jobs | ⚠️ Only `SendTelegramMessage`. Missing: parse-upload, confirm-import/process, plan-trips, reschedule-failed |
| API layer | ❌ `routes/api.php` is the Laravel stub (186 bytes). No controllers, Form Requests, Resources, or Policies yet |
| Migrations | ❌ **Two overlapping sets** (`083xxx–084xxx` per-table + newer `100100–100500` grouped/Pg-helper set) — both create the same tables, so `migrate` fails partway (only 6 ran, on SQLite). Fix: keep the `100xxx` set + its trigger migration, retire the rest, fresh-migrate on PostgreSQL |
| Database | ❌ `.env` has no `DB_*` (SQLite default). PostgreSQL not yet configured |
| Seeders/factories | ❌ Only default `DatabaseSeeder` + `UserFactory`. No sample data (brief §11) yet |
| Tests | ❌ Only Laravel example tests |
| Frontend | ❌ Not created yet |
| Git | ❌ `C:\projects\invoice-delivery-system` is not a git repo (this Desktop folder is an empty repo) |

**Conclusion:** ~⅓ of the Phase 1 backend foundation (schema draft, models, enums, core services) exists.
Phase 1 = fix migrations + PostgreSQL → complete services/jobs → API → seeders/factories/tests → React frontend.

---

## 2. Database schema (PostgreSQL, Laravel migrations)

Conventions: `id()` PK · `timestampsTz()` · `created_by → users` · `softDeletesTz()` where records must
never be hard-deleted · money `numeric(12,2)`, qty `numeric(12,3)` · lists as `jsonb` ·
status/type = `string` + CHECK constraint + PHP backed enum · FKs with explicit `onDelete` ·
partial indexes on open jobs (`WHERE status IN ('SCHEDULED','ASSIGNED')`) · freezer-only DB trigger as safety net.

### Master data
| Table | Columns (beyond id/timestamps) | Constraints / indexes |
|---|---|---|
| `zones` | name, route_order, notes, active | name unique |
| `products` | item_code, name, delivery_type (F/C/N, nullable until set), unit, carton_qty, weight_kg, volume_carton_equiv, active | item_code unique; CHECK type + qty>0 + weight≥0 |
| `customers` | customer_code, name, phone, telegram_chat_id, payment_terms (COD/CREDIT), credit_days, credit_limit, default_receiving_start/end, delivery_days `jsonb` (ISO 1=Mon..7=Sun; `[]`=any), active | customer_code unique |
| `customer_addresses` | customer_id, branch_name, address_text, lat, lng, zone_id, receiving_start/end, is_default | FK customer/zone; partial unique: one default per customer |
| `trucks` | plate_no, truck_type (FREEZER/CHILL/NORMAL), capacity_cartons, capacity_kg, max_stops, default_driver_id, active | plate_no unique |
| `drivers` | user_id, name, phone, telegram_chat_id, active | FK users |
| `holidays` | date, name | date unique |
| `settings` | key, value (`jsonb`), group | key unique (cut-offs per type, alert times, `allow_normal_on_chill`, max stops, defaults) |
| `excel_mappings` | name, layout (LINE/HEADER), mapping `jsonb`, is_default | template per upload format |

### Transactions
| Table | Columns | Constraints / indexes |
|---|---|---|
| `upload_batches` | file_name, storage_path, uploaded_by, total/ok/error/duplicate_rows, status (VALIDATED/CONFIRMED/CANCELLED) | FK users |
| `upload_rows` | batch_id, row_number, raw_json `jsonb`, status (OK/ERROR/DUPLICATE/HOLD), error_messages `jsonb` | FK batch; index (batch_id, status) |
| `invoices` | invoice_no, invoice_date, customer_id, customer_address_id, amount, payment_terms, batch_id, status, delivery_date | invoice_no unique; indexes date/status/customer |
| `invoice_lines` | invoice_id, product_id, qty, unit, amount, delivery_type (copied from product) | CHECK qty>0 |
| `delivery_jobs` | invoice_id, delivery_type, total_cartons, total_kg, scheduled_date, status, trip_stop_id (nullable), attempt_no | partial index on open jobs; CHECK cartons>0 |
| `trips` | trip_no, trip_date, delivery_type, truck_id, driver_id, status, approved_by/at, temp_at_loading | trip_no unique; index (trip_date, delivery_type) |
| `trip_stops` | trip_id, stop_sequence, customer_id, customer_address_id, status, arrived_at, completed_at, gps_lat/lng, receiver_name, signature_path, photo_paths `jsonb`, failure_reason, notes | unique (trip_id, stop_sequence) |
| `stop_job_results` | trip_stop_id, delivery_job_id, result (DELIVERED/PARTIAL/FAILED), accepted/returned_qty `jsonb`, return_reason | unique per job; **freezer-only trigger** |
| `returns` | delivery_job_id, product_id, qty, reason (MELTED/WARM/DAMAGED/WRONG_ITEM/REFUSED/OTHER), photo_path, credit_note_no | CHECK qty>0 |
| `cash_collections` | trip_stop_id, invoice_id, amount, method (CASH/ABA/BANK/OTHER), reference | CHECK amount≥0 |
| `driver_cash_handover` | trip_id, expected_amount, received_amount, difference, received_by, received_at | one per trip |
| `invoice_returns` | invoice_id, returned_at, received_by | one per invoice (accounting confirms signed copy) |
| `payments` | invoice_id, amount, method, reference, paid_at | Phase 3, table created now |
| `status_history` | entity_type, entity_id, from_status, to_status, changed_by, changed_at, note | **every status change**; index (entity_type, entity_id) |
| `alerts` | type, entity_type, entity_id, message, recipient_role/user, sent_via, sent_at, resolved_at | index unresolved |
| `idempotency_keys` | key, user_id, endpoint, response `jsonb`, created_at | Phase 2 driver-offline sync de-dup |

Plus Laravel defaults: `users`, `personal_access_tokens` (Sanctum), spatie `roles/permissions/*`, `jobs`, `cache`.

### Statuses
- **Invoice:** `UPLOADED → SCHEDULED → ON_TRIP → DELIVERED | PARTIAL | FAILED → INVOICE_RETURNED → PAID → CLOSED` (derived from jobs)
- **Delivery job:** `PENDING → SCHEDULED → ASSIGNED → PICKED → LOADED → OUT_FOR_DELIVERY → DELIVERED | PARTIAL | FAILED → RESCHEDULED`
- **Trip:** `PLANNED → APPROVED → LOADING → ON_ROAD → COMPLETED → CLOSED`
- **Stop:** `PENDING → ARRIVED → DONE | FAILED`

### Hard rules (enforced in service + model validation + DB trigger)
1. Freezer truck = Frozen goods only. Chill truck = Chill only (+ Normal only if `allow_normal_on_chill`, default **false**).
2. Cut-off default 15:00 per type → next working day (skip Sundays + `holidays`, honor customer `delivery_days`).
3. Failed job → auto-reschedule next working day, `attempt_no+1`; alert at `attempt_no ≥ 3`.
4. Driver sees/updates **own trips only** (Policy + route scope). Every status change → `status_history`.

---

## 3. Folder structure (target monorepo)

```
invoice-delivery-system/
├─ backend/                          # Laravel API
│  ├─ app/
│  │  ├─ Enums/                     ✅ exists (15)
│  │  ├─ Models/                    ✅ exists (26)
│  │  ├─ Services/
│  │  │  ├─ Delivery/               ClassifyAndSplit ✅ · Schedule/WorkingCalendar ✅
│  │  │  │                          LoadingCompatibility ✅ · InvoiceStatusResolver ✅
│  │  │  │                          + TripPlanningService · RescheduleService  ← to build
│  │  │  ├─ Upload/                 ← to build: ExcelParseService, RowValidationService, ConfirmImportService
│  │  │  ├─ Alerts/                 AlertService ✅ · TelegramClient ✅
│  │  │  └─ Settings/               SettingsRepository ✅
│  │  ├─ Jobs/                     SendTelegramMessage ✅ + ParseUploadBatch, ProcessConfirmedBatch,
│  │  │                            PlanTripsForDate, RescheduleFailedJob                  ← to build
│  │  ├─ Http/Controllers/Api/V1/   ← to build (Auth, Dashboard, MasterData×6, Uploads, Invoices,
│  │  │                            DeliveryBoard, Trips, Driver, Handovers, Settings, Users, Alerts)
│  │  ├─ Http/Requests/  Http/Resources/  Policies/        ← to build
│  │  ├─ Notifications/  Support/ (Pg.php ✅)  Console/ (scheduler: plan at cut-off, EOD alerts)
│  ├─ database/{migrations (consolidated 100xxx set), seeders, factories}
│  ├─ routes/api.php (/api/v1) · config/ · tests/{Feature,Unit}
│  └─ .env.example (pgsql, queue=database) · README.md
└─ frontend/                         # React+Vite+TS+Tailwind SPA (to create)
   └─ src/{ pages/{office,driver}, components/ui (shadcn), lib/{api.ts (axios+TanStack Query)},
            hooks/, i18n/ (en + kh stub, Noto Sans Khmer), routes.tsx, main.tsx }
```

Local dev (Windows/PowerShell, no Docker): `php artisan serve` (:8000) + `npm run dev` (:5173, Vite proxy → API) ·
`php artisan queue:work` · `php artisan schedule:work`.

---

## 4. API endpoints (`/api/v1`, Sanctum; `P2`/`P3` = later phases)

- **Auth:** `POST /login` · `POST /logout` · `GET /me` · `POST /driver/login` (token)
- **Dashboard:** `GET /dashboard/summary?date=`
- **Master data (paginated CRUD):** `/products` (+`POST /products/import`) · `/customers` (+nested `/customers/{id}/addresses`, map pin lat/lng) · `/zones` · `/trucks` · `/drivers` · `/holidays`
- **Excel upload:** `POST /upload-batches` (multipart) · `GET /upload-batches[/{id}]` · `GET /upload-batches/{id}/rows?status=` · `GET /upload-batches/{id}/errors.xlsx` · `POST /upload-batches/{id}/confirm` · `POST /upload-batches/{id}/cancel` · CRUD `/excel-mappings`
- **Invoices:** `GET /invoices?search=&status=&date=` · `GET /invoices/{id}` (lines + jobs + POD + history)
- **Board/jobs:** `GET /delivery-board?date=&zone=` · `GET /delivery-jobs?date=&type=&status=`
- **Trips/planning:** `GET /trips` · `GET /trips/{id}` · `POST /trips/plan {date,type}` · `PATCH /trips/{id}` (truck/driver/status) · `POST /trips/{id}/stops/{stop}/move-job` · `POST /trips/{id}/approve` · `GET /trips/{id}/pick-list.pdf|trip-sheet.pdf|loading-list.pdf`
- **Driver (P2):** `GET /driver/trips/today` · `GET /driver/trips/{id}` · `POST /driver/trips/{id}/start` · `POST /driver/stops/{id}/arrive` · `POST /driver/stops/{id}/complete` (multipart photos/signature/COD, `Idempotency-Key` header)
- **Handover/accounting:** `GET /handovers?date=&driver=` · `POST /handovers/{trip}/confirm` · `GET/POST /invoice-returns`
- **Settings/users/alerts:** `GET/PUT /settings` · `GET/POST/PUT/DELETE /users` (+roles) · `GET /alerts?unresolved=1`
- **Reports (P4):** `GET /reports/*` + Excel export · OpenAPI at `/docs` (Scramble, auto-generated)

---

## 5. Screens

**Office (`/app`, desktop-first, role-hidden menus):**
1. Dashboard — today by F/C/N × status, trips on road, failed stops, unreturned invoices, cash to reconcile
2. Excel Upload — upload, progress, OK/ERROR/DUPLICATE/HOLD summary + filters, error-Excel download, confirm import, batch history
3. Invoices — searchable list (type badges F/C/N), detail: lines, jobs, POD, status history
4. Delivery Board — F/C/N lanes × status columns, filter date/zone
5. Trip Planning — proposed trips, capacity bars, stop map, drag-drop jobs between trips, Approve, print pick/trip/loading sheets
6. Trips — list + detail with live stop progress
7. Returns & Exceptions — failed/partial jobs, return photos, credit notes (P2 depth)
8. Invoice & Cash Handover — per driver/day expected vs received, differences
9. Master Data — Products (+Excel bulk import), Customers+Addresses (map pin picker), Zones, Trucks, Drivers, Holidays
10. Settings — cut-offs, alert times, compatibility switch, Excel mapping templates, Telegram token
11. Users & Roles · 12. Reports (P4)

**Driver PWA (`/driver`, mobile-first, Khmer-ready, offline queue in IndexedDB + idempotency keys):**
Login → Today's trip (stops in order, map, call, navigate) → Start trip (temp at loading) →
Stop: Arrived (GPS+time) → per invoice Delivered/Partial(qty)/Failed(reason) → photo → signature → receiver → COD cash → Done → End-of-trip summary.

---

## 6. Phase 1 build order (each step tested before the next)

1. **Migrations + PostgreSQL:** retire duplicate `083xxx–084xxx`/`091116` set; `.env` → `pgsql`/`invoice_management_system`; `migrate:fresh` + trigger verify.
2. **Models/enums verify** against §2 (relations, casts, `Pg` checks, observers for compatibility + status_history).
3. **Upload pipeline:** `ExcelParseService` (chunked, mapping templates, line layout first) → `RowValidationService` (§7.2 rules) → confirm-import transaction → dispatch processing. Sample `invoice-upload-template.xlsx`.
4. **Engine:** complete `ClassifyAndSplitService` → `ScheduleService` (cut-off/Sunday/holiday/delivery_days) → **`TripPlanningService`** (zone order → receiving window → nearest-neighbour; capacity cartons/kg/stops; overflow → next truck or UNASSIGNED+alert) → `RescheduleService`; scheduler commands (plan at cut-off, EOD alerts) + "Plan now".
5. **API:** controllers/Form Requests/Resources/Policies/middleware per §4; Scramble docs check.
6. **Seeders/factories:** sample F/C/N products, 30 customers / 5 Phnom Penh zones (BKK1, Toul Kork, Sen Sok, Chamkarmon, Daun Penh), 6 trucks (2/type), 6 drivers, demo users per role, holidays, default settings, sample invoice Excel.
7. **Tests (Pest/PHPUnit):** Excel validation, classify/split, scheduling/cut-off, trip planning (capacity, compatibility, freezer-only trigger), failed-job reschedule, driver-owns-trip policy. All green.
8. **Frontend scaffold:** Vite+TS+Tailwind, auth/session, i18n (en/kh), office shell + Phase 1 screens (Dashboard, Upload, Invoices, Board, Trip Planning, Trips, Master Data, Settings, Users); Vitest smoke tests.
9. **Phase report:** what was built, how to run (PowerShell commands), how to test, what's next (Phase 2 driver PWA).

Defaults (§13, all in Settings): line layout · multiple uploads/day · split F/C/N jobs · no Normal-on-Chill ·
cut-off 15:00/type · max 20 stops/trip · fixed zone order + nearest neighbour · COD+credit ·
multi-branch customers · invoice-return alert 18:00.
