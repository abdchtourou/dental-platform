# Backend requests: summary by severity

Every item of docs/backend_requests.md (#1–#32, phases F0–F5), grouped for fixing the backend
(`../backend`). Each line gives the number, the web screen that currently works around it, and the
proposed fix. The details and the exact observations are in docs/backend_requests.md under the same number.

> **F6 status:** all of #1–#32 were fixed by the backend commit `1f79eaf`; the web removed its workarounds
> (table in docs/backend_requests.md, «Status after the backend fixes»). Only #23 (grouped ledger) stays as it
> was. New in F6: #33 (DELETE reason in the query string) and #34 (information on public task-photo URLs).

## 1. Security or correctness

| # | Problem | Screen that works around it | Proposed fix |
|---|---|---|---|
| 5 | Without `Accept: application/json`, an unauthenticated API request answers 500 «Route [login] not defined» with a stack trace (APP_DEBUG) | Every screen (the web always sends the header) | Always render JSON for `api/*` (`shouldRenderJsonWhen` in bootstrap/app.php), so no request can get an HTML error or a stack trace |
| 14 | `GET /admin/activation-attempts?success=true` → 422 (the `boolean` rule only accepts 1/0) | Activation log (sends 1/0) | Normalise `true`/`false` before validating (`filter_var`), or document `0|1` in the spec |
| 18 | Same for `GET /admin/offices?overdue=&credit_owed=` | Offices (sends 1) | Same as #14 |
| 25 | `DELETE /admin/task-images/{id}` exists, but no admin answer contains task photos or their ids, so it can't be used | None (no removal UI) | Return the student's tasks with photo ids and short-lived signed thumbnail URLs in `GET /admin/students/{id}` (and/or the report's booking task) |
| 7 | `\DomainException` errors share generic codes (`conflict`, `unprocessable`) with English messages | University courses and tiers, offices (English texts mapped to Arabic in `src/lib/errorMessage.ts`) | Specific codes: `task_in_use`, `tier_in_use`, `course_required`, `course_count_too_high`, `commission_not_below_price`, with Arabic messages |
| 3 | Admin error messages are English (`invalid_credentials`, `account_disabled`, `forbidden`, `mfa_required`, `unauthenticated`) | Login, every 401/403 (codes translated in `src/i18n/ar.ts`) | Arabic messages on admin routes (the panel shows `message`) |
| 20 | F4 messages are English: `receipt_already_used`, `manual_credit_cap_reached`, `course_already_held`, `course_not_in_university`, `course_inactive`, `same_university`, `card_visibility_unchanged`, «The adjustment amount cannot be zero.» | Offices (payment, adjustment), student profile modals | Arabic messages |
| 28 | F5 messages are English: `report_closed`, `cannot_change_own_access`, `last_super_admin`, `cannot_reset_own_mfa`, `current_password_incorrect`, `password_unchanged` | Report drawer, panel users, my account | Arabic messages |
| 26 | Dashboard `needs_action[].label` is English and `target` is an API path | Home «يحتاج إجراء» (Arabic text and page routes mapped by `key`) | Arabic labels (or document that clients use `key`), optional per-item detail (batch codes, first report, office name) |
| 27 | `role_description` is English | Panel users (frame text per role, API text as tooltip) | Arabic descriptions in `config/admin_permissions.php` |
| 15 | The seeder writes failure codes, alert types, auto actions and a document type the services never produce (`card_not_found`, `repeated_wrong_codes`, `device_frozen_24h`, `university_id`…) | Activation log, fraud alerts, verification («سبب آخر (code)», «تنبيه (type)») | Align the seed with config/activation.php and config/verifications.php |

## 2. Contract / OpenAPI

| # | Problem | Screen that works around it | Proposed fix |
|---|---|---|---|
| 1 | `nav-badges.overdue_offices` typed `string` (it is an integer) | Sidebar badges (`Number(...)`) | `integer, minimum 0` |
| 2 | `GET /admin/me` → `admin` refers to `User` (the server returns the Admin model) | Session store (`asProfile`) | An `Admin` schema used by login, login/mfa, me and admins |
| 4 | `POST /admin/login` returns three shapes; the spec documents one | Login / MFA (runtime checks) | `oneOf` with the session, MFA-challenge and MFA-setup shapes |
| 6 | Catalog answers typed loosely (`data: string`, bare arrays) | Universities, courses, tiers, offices (`src/api/catalog.ts`) | Real schemas (universities with `counts`/`journey`, courses with `task_definitions`, offices with `balance`/`overdue`) |
| 10 | Batch routes: no request bodies, bare-array responses | Batches, wizard, drawer (`src/api/batches.ts`, two casts) | Request bodies `{university_id, tier_id, quantity}` and real responses (list with `counts`, detail with `stages`, preview `warnings`, export `download_url`, disable hint) |
| 16 | Verifications, fraud alerts and activation attempts typed loosely; English review `hint` | Verification queue, activation log (`src/api/verifications.ts`, `src/api/monitoring.ts`) | Schemas with `pending_count` / `open_count`; Arabic hint |
| 19 | Payments, ledger, offices list and students list typed loosely | Offices, students (`src/api/finance.ts`, `src/api/students.ts`) | Schemas for office rows, ledger `{office, data, meta}`, payment `{entry, balance, overpayment}`, student rows |
| 29 | Patients, reports, report actions, dashboard and admins typed loosely | Patients, report drawer, Home, panel users (`src/api/patients.ts`, `src/api/admins.ts`) | Schemas for patient rows (`monthly_cancellations`), reports (`open_count`, `actions`), dashboard, `Admin` rows |
| 12 | Verification detail doesn't say whether the document is an image or a PDF | Document viewer (tries `<img>` first, then offers the download) | Add `document.mime` (or `is_image`) |
| 13 | Fraud alert `details` is English free text; `subject` and `student_id` aren't returned | Fraud alerts (Arabic title per type, English text as «تفاصيل النظام») | Return `student {id, full_name}`, the subject (`device_id` / `serial`) and counts; or Arabic details |
| 22 | Manual-credit reasons have no labels | Manual credit modal (labels from frame 43) | Return labels with the reasons (or document them) |

## 3. Nice to have

| # | Problem | Screen that works around it | Proposed fix |
|---|---|---|---|
| 8 | A course's academic year can't be changed (`PUT /admin/courses/{id}`) | Course modal (year read-only when editing) | Product decision; accept `academic_year` if it may change |
| 9 | Journey has no per-step counts (activations, waiting batch codes) | University page (sums from the batches list) | Per-step counts in `journey` |
| 31 | Dashboard journey has no waiting batch codes | Home («—» under printing and delivery) | Same data as #9 in `journey.selected` |
| 17 | No device platform in the activation log | Activation log (raw device id) | Store and return the platform/model sent by the app |
| 21 | Student detail lacks the patient-card published state and task count, the device platform, and the pending verification id | Student profile («ظاهر / مخفي», raw device, «راجع وثيقته» opens the queue) | Add those fields |
| 23 | Ledger returns one row per activation (frames group them) | Office statement (one row per entry, paginated) | A grouped view or summary block |
| 24 | The overdue threshold (30 days) isn't exposed | Office statement (says how long ago, not the limit) | Return `office_overdue_days` |
| 30 | Patient list: last booking without the student; only `q` as filter | Patients table (status only) | Add the last booking's student name; optional filters |

## 4. Information only (no change requested)

| # | Note |
|---|---|
| 11 | The e2e tests run a second backend on a scratch database purely with environment overrides; an official `.env.testing`/e2e profile would be welcome |
| 32 | `last_super_admin` (409) can only happen when two super admins demote each other at the same instant; the web explains it and the e2e test simulates it |
