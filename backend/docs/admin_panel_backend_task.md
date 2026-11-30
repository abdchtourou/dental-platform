# Task: build the Admin Panel backend (Laravel API) — phase by phase

You are continuing an existing Laravel project (MySQL, Sanctum). Do NOT start from scratch and do NOT rewrite what already works. First explore the repo, then implement the phases below **one at a time**, stopping at the end of each phase.

## 0. Read first
- `routes/api.php`, `app/Models/*`, `app/Services/**`, `app/Http/Controllers/Api/**`, `database/migrations/*`, `database/seeders/DatabaseSeeder.php`
- `docs/dental_platform_schema_v2.md` (schema reference, if present) and `docs/` PRD (Silah Admin Console PRD, if present). **Migrations are the source of truth** if they disagree with the docs.
- Report in a few lines what already exists, then start Phase 0.

## 1. Product context
A platform connecting dental students (4th/5th year) with patients who need treatment. Students get access by buying **printed scratch cards** (QR) from distribution **offices** near universities. The admin panel (this task) manages universities, courses, card tiers, offices, card batches, cash settlement with offices, student verification, support actions, patient reports and fraud monitoring. The student app, patient app and the card **activation service** are NOT part of this task (see "Out of scope").

## 2. Existing conventions (follow them)
- Three Sanctum guards: `admin`, `student`, `patient`. `Admin`, `Student`, `Patient` extend `Authenticatable` and use `HasApiTokens`. Admin routes live in `routes/api.php` under `prefix('admin')` → `middleware('auth:admin')`.
- Layering: **thin controllers** (inline `$request->validate()`, call a service, return JSON) and **services** in `app/Services/Admin/*Service.php` holding all business logic. Services never touch HTTP objects; they receive arrays/models and throw `\DomainException($message, $httpStatus)`.
- Passwords are hashed with `Hash::make()` inside services. **Do not add a `hashed` cast** (would double-hash).
- `prefix_locked` and `next_serial` on `universities` are system-managed (not in `$fillable` `LedgerEntry` is append-only (model throws on update/delete). `Card` hides `activation_code_hash` / `backup_code_hash`.
- Money = whole SYP as `unsignedBigInteger`/`bigInteger`, never decimals.
- Locked product decisions: credit is **per course** (`card_tiers.course_count`, `subscriptions.course_id` nullable until the student picks the course); years were only `4th`/`5th` (superseded 2026-11-29: years are now the `academic_years` table, see docs/booking_rules.md and TODO.md); there is no `course_types` table; max patients per task = `course_task_definitions.patients_per_task`; a student cannot add the same task template twice (`unique(subscription_id, definition_id)`); "course completed" = `subscriptions.completed_at`; student login = email + password.
- This is a development database: editing original migration files + `php artisan migrate:fresh --seed` is fine. **List every schema change you make** and keep `docs/dental_platform_schema_v2.md` in sync.

## 3. Roles and permissions (enforce on the server for every endpoint)
Roles: `super_admin` (SA), `auditor` (AUD), `support` (SUP). Put the matrix in ONE config file so it is easy to change (some cells are assumptions pending confirmation).

| Capability | SA | AUD | SUP |
|---|---|---|---|
| Dashboard / stats / read lists | ✓ | ✓ | ✓ |
| Manage universities, courses, tiers, offices (writes) | ✓ | — | — |
| Create/generate batches, export for print | ✓ | — | — |
| Approve large batches | ✓ | ✓ | — |
| Deliver / disable a batch | ✓ | — | — |
| Record cash collection from an office | ✓ | ✓ | — |
| Review verification requests | ✓ | ✓ | — |
| Manual credit | ✓ | ✓ (no cap) | ✓ (max 2 manual credits per student) |
| Correct a student's university | ✓ | ✓ | ✓ |
| Handle patient reports | ✓ | ✓ | ✓ |
| Review fraud alerts | ✓ | ✓ | — |
| Card lookup, activation log | ✓ | ✓ | ✓ |
| Manage panel users | ✓ | — | — |

**Hard rule:** no admin endpoint may cancel, delete or edit a booking. Admin intervention is at account level only.

## 4. Cross-cutting requirements
- **Role middleware** (e.g. `rery request and at login; update `last_login_at` on login.
- **Audit log**: an `AuditLogger` service writing `audit_logs` (actor, action, entity, entity_id, payload, reason), called **inside the same DB transaction** as the sensitive operation. Log: batch create/approve/export/deliver/disable, office payment, verification decision, manual credit, university change, report actions, university/course/tier/office changes, admin role changes.
- **Unified errors**: introduce `ApiException` (http status, string `code`, message) and render it (and `\DomainException`) globally in `bootstrap/app.php` as JSON `{ "code": "...", "message": "...", "field": "..."? }`; remove the repeated try/catch from existing controllers without changing their behaviour.
- **Pagination/search** on lists: `page`, `page_size` (default 20), `q`.
- **Concurrency/idempotency**: row locks (`lockForUpdate`) inside transactions for serial ranges and money operations; `Idempotency-Key` header on `POST /batches` and `POST /offices/{id}/payments`.
- **Security**: secret activation codes must never be stored in plaintext in the DB, never logged, never returned by any API. Store documents/exports on a **private** disk and expose them only through short-lived signed URLs.
- **Tests**: add feature tests for each phase (role matrix, validation, the critical rules below). Run the full suite before finishing a phase.
- **Dev data**: extend the seeder (local env only) with one course + tasks, one tier and one office for university 1 so flows can be tried after `migrate:fresh --seed`.

## 5. Phases (stop after each one and summarize)

### Phase 0 — Foundation
Role middleware + permission config, inactive-admin check, `last_login_at`, `AuditLogger`, `ApiException` + global handler, apply role middleware to the existing universities/courses/tiers/offices routes (writes SA-only, reads any admin), `GET /admin/me` (role + permissions), tests.

### Phase 1 — University setup journey
Compute in the backend (never stored) for each university a 7-step `journey` `progress` k/7 and `status` (`activation_paused` if `accepts_activation=false`, else `operating` at 7/7, else `setup_in_progress`). Step completes when: 1 ≥1 course · 2 ≥1 tier · 3 ≥1 office · 4 ≥1 batch · 5 a batch is `printed` or later · 6 a batch is `delivered` (or disabled after delivery) · 7 ≥1 successful activation. Expose it on `GET /universities` and `GET /universities/{id}` with counts (courses/tiers/offices). Rule: changing a locked prefix → 409.

### Phase 2 — Batches and cards (critical path)
Schema change: add batch states `pending_approval` and `generating` to `batches.state`. Lifecycle: `pending_approval → generating → generated → printed → delivered → disabled`. A card can only be activated when its batch is `delivered` (activation service comes later).
- `POST /batches/preview` `{university_id, tier_id, quantity}` → serial range (`PFX-000001` → `PFX-00xxxx`), total value = quantity × tier price, warning if it is the university's first batch (prefix will lock). Only universities that have tiers; quantity 1–10,000.
- `POST /batches` (SA): in ONE transaction lock the university row, reserve `serial_start = next_serial`, advance `next_serial` by quantity, lock the prefix, create the batch with code `B-####` (from the batch id). No overlapping serials even under concurrent requests. If quantity ≥ `LARGE_BATCH_THRESHOLD` (config, default 2000) state = `pending_approval` until `POST /batches/{id}/approve` (SA/AUD); otherwise dispatch the generation job.
- **Generation job** (queue; must be idempotent — rely on `unique(batch_id, serial_no)`): per card create `serial_no`, `serial` (`PFX-` + 6 digits), a random high-entropy **activation code** (under the scratch layer) and a human-typable **backup code**. Store only **HMAC-SHA256 hashes** (key from env `CARD_HASH_KEY`, compare with `hash_equals`). Keep the plaintext codes only in an **encrypted temporary file** on the private disk until export. Insert cards in chunks. Finish with state `generated`.
- `POST /batches/{id}/export` `{format: CSV|PDF}` (SA, only when `generated`): returns a one-time signed URL valid 15 min; sets `exported_at`, state → `printed`, then **deletes the plaintext source**; a second export request → 409. Implement **CSV first** (`serial, activation_code, backup_code`); PDF with QR codes (external QR = serial, hidden QR = activation code) as a follow-up step. If the file is lost the answer is: disable the batch and generate a new one (no re-export).
- `POST /batches/{id}/deliver` `{office_id}` (SA, only `printed`): office must belong to the same university; state → `delivered`, `delivered_at`. If the office deal type is `prepaid`, append a ledger entry `delivery` = quantity × (price − commission) (positive = office owes us). No office → clear error telling the admin to add one.
- `POST /batches/{id}/disable` (SA, only `delivered`, needs explicit confirmation flag): unactivated cards stop working, already-activated ones stay valid.
- `GET /batches` with state filters (all / awaiting print = `generated` / awaiting delivery = `printed` / at offices = `delivered`) and counts; columns: code, university, tier, quantity, stage, office, activated count (x of y), next action. `GET /batches/{id}` with stage indicator.
- `GET /cards/{serial}` (all roles): serial regex `^[A-Za-z]{2,4}-?\d{1,6}$`, case-insensitive; returns details + computed status by priority `consumed → disabled → not_yet_delivered → ready_to_activate`, university, tier, batch, office, batch stage; if consumed: who (student), method, time. Never return codes/hashes. Not found → 404 with a hint of the correct format.

Tests: no overlapping ranges across sequential and simulated concurrent creations, export only once, state-transition guards, hashes never exposed, role matrix.

### Phase 3 — Offices finance
- Office balance = SUM of `ledger_entries.amount` (computed, not stored). Sign convention: positive = office owes us; a collection is negative.
- `GET /offices/{id}/ledger`: university, deal type, cards received, last settlement, entries newest first.
- `POST /offices/{id}/payments` `{amount, receipt_no}` (SA/AUD): both required, `receipt_no` unique across payment entries, accept Arabic-Indic and Latin digits; appends a negative entry, updates `last_settlement_at`, idempotent.
- `overdue` flag: balance > 0 and last settlement older than `OFFICE_OVERDUE_DAYS` (config, default 30). Corrections are made by reverse entries (type `adjustment`), never edits.

### Phase 4 — Verification review (admin side)
- `GET /verifications?status=PENDING` oldest first; detail with the document via a signed temporary URL.
- `POST /verifications/{id}/decision` `{decision: approved|rejected, reason?}`: approve → `students.eligibility_status = verified`; reject requires a reason from a fixed list (unclear image, name mismatch, university mismatch, expired document) → `rejected` + `students.rejection_reason`. A second decision on an already-decided request → 409. Leave a clear hook where notifications will be sent later.

### Phase 5 — Students and support
- `GET /students` (search by name / university number / phone, status filter, pagination) and `GET /students/{id}` (university, year, university number, device, failed attempts x/5, card visibility, bookings summary, subscriptions with source = card serial or manual reason + ticket, expiry, `held`).
- `POST /students/{id}/manual-credits` `{course_id, reason (qr_unreadable|damaged_card|print_error), ticket_ref}`: both reason and ticket required; the course must belong to the student's university; validity 180 days; creates a `subscriptions` row with `source = manual`; SUP is capped at 2 manual credits per student (enforced in the service).
- `POST /students/{id}/change-university` `{university_id}`: existing subscriptions get `held = true`; if the student has no credit, just move them. All roles.
- Every support action is audit-logged with reason/reference.

### Phase 6 — Patients and reports
- `GET /patients/stats` (registered patients, active bookings, expired this week, open reports), `GET /patients` (name, city, medical alerts, last booking status, monthly cancellations x/3).
- `GET /reports`, `POST /reports/{id}/actions` `{action: WARN|HIDE_CARD|CLOSE}`: `WARN` keeps the report open; `HIDE_CARD` sets `students.card_visibility = false` and closes the report; `CLOSE` closes it. Notifications are a later hook. No booking-level admin actions.

### Phase 7 — Monitoring, panel users, dashboard
- `GET /activation-attempts` (filters: success, university, date range, pagination) and `GET /fraud-alerts`, `POST /fraud-alerts/{id}/review` (SA/AUD). These read data produced by the future activation service, so they may return empty lists for now.
- Panel users (SA only): `GET /admins`, `POST /admins` (create with a role; invite email is a later hook), `PATCH /admins/{id}` (change role, activate/deactivate). Guard: an admin cannot deactivate themselves or remove the last super admin.
- `GET /nav-badges` (pending verifications, open reports, open fraud alerts, generated-not-exported batches) and `GET /dashboard`: activations this month, total owed by offices, verified students, activation rate = activated ÷ all cards in delivered batches, a "needs action" list, and the journey of a selected university.

## 6. Out of scope for this task
Student/patient app endpoints (registration flows exist; document upload, course picking, task entry, booking), the **activation service** (8 ordered checks, rate limiting, device freeze, fraud rules — a separate task; keep card status computation and batch-state checks ready for it), push/email notifications, 2FA (TOTP), activation simulator, exportable reports.

## 7. Working agreement
- Work **one phase at a time**. At the end of each phase: list files created/changed, any schema changes, assumptions you made, how to run the tests, and example requests (path, method, body) so I can add them to my Hoppscotch collection.
- Reuse existing code and style; do not refactor unrelated files.
- If a requirement is ambiguous, pick the simplest option consistent with the rules above, state the assumption, and continue — do not block.
- Never print or log secret card codes.
