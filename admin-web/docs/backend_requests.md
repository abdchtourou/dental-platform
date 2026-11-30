# Backend requests

Gaps and bugs found in `../backend` while building the admin web. The backend was not modified;
each entry says how the web app works around it.

## Status after the backend fixes (F6)

The backend commit `1f79eaf` («Admin console contract fixes (backend_requests #1-#32)») and the regenerated
`docs/openapi.json` fixed every entry below. In F6 the web adopted them and removed each workaround:

| # | Workaround removed in F6 | Now |
|---|---|---|
| 1 | `Number(...)` on nav badges | typed integers |
| 2, 4 | `asProfile`, runtime checks of the three login shapes | generated `Admin`, `AdminSession` / `MfaChallenge` / `MfaSetupSession` |
| 3, 7, 20, 28 | English-text regexes and the code → Arabic table | the server's Arabic `message` (a few codes keep a local text that says what the screen did next, or a live wait time) |
| 6, 10, 16, 19, 29 | hand-written types and `as unknown as` casts in `src/api/*` | `Schemas[...]` from the generated file, no casts |
| 9, 31 | activations summed from the batch list; «—» under printing/delivery on Home | per-step `count`, `waiting_batches`, `journey.activations` on both pages |
| 12 | `<img>` tried first, then a download | `document.kind`: images inline, PDF/other a download link straight away |
| 13 | Arabic title + English «تفاصيل النظام» | `details_ar`, student link, device / serial links |
| 14, 18 | booleans sent as 1/0 | `true` / `false` |
| 15 | labels for seeder-only codes | removed |
| 17, 21 | raw device id; «ظاهر/مخفي» only; «راجع وثيقته» opened the queue | «Android · …» (activation log, profile); «منشور · المهام: N»; the pending request opens directly |
| 22 | reason labels from the frame | API labels (local ones as fallback) |
| 24 | days since settlement only | plus the threshold («المهلة ٣٠ يوماً») |
| 25 | no photo removal | task photos on the student profile with removal (F6) |
| 26 | one Home row per key, English label | one row per batch / report / office (API `items`), API Arabic labels |
| 27 | role description tooltip in English | Arabic |
| 30 | status only | status + the last booking's student |
| 8 | year read-only when editing a course | editable; 409 `course_in_use` shown |
| 23 | — | **not changed** (no grouped ledger in the API): still one row per entry |
| 11, 32 | information only | — |

**Reseed needed (dev database):** the backend edited two original migrations (`activation_attempts.platform`,
`fraud_alerts.meta`). Your dev database on :8000 needs `php artisan migrate:fresh --seed` before the activation
log and fraud alerts work there. The e2e scratch database is rebuilt by every test run.

## F6

### 33. `DELETE /admin/task-images/{id}`: the reason travels in the query string
- **Seen:** the contract declares `reason` as a required query parameter (no request body). Query strings end up in
  web-server and proxy access logs; a moderation reason may describe a patient.
- **Ask:** accept and document a JSON body `{reason}` for this DELETE (Laravel already reads it from the body), so
  clients can keep it out of URLs.
- **Workaround:** the web follows the contract (query string) and the confirmation dialog says the reason is
  stored in the audit log; it asks for a short factual reason.

### 34. Task photos are public URLs under `APP_URL/storage`
- **Seen:** `TaskImageRef.url` is a permanent public URL (photos are shown to patients). It depends on the
  `public/storage` link and on `APP_URL`.
- **No change requested.** Production needs `php artisan storage:link` and a correct `APP_URL`; the panel's
  Content-Security-Policy must allow images from that origin (docs/DEPLOYMENT.md). The e2e backend serves them from
  its scratch storage through a small router (`scripts/e2e-backend.mjs`).

## F7 (academic years)

### 35. BLOCKER: `migrate:fresh --seed` fails since `c34ce15`
- **Seen:** `DatabaseSeeder::seedDevData()` still looks courses up by the removed column:
  `$university->courses()->firstOrCreate(['name' => 'مداواة الأسنان', 'academic_year' => '5th'], …)` (and the same
  pattern for «تعويضات ثابتة», «جراحة الفم» and the second «مداواة الأسنان», around lines 146, 170, 177, 279). The
  `academic_year` mutator works when writing, but `firstOrCreate` puts the key in a `WHERE`:
  `SQLSTATE[42S22]: Unknown column 'academic_year' in 'where clause'`. `SeederTest` doesn't catch it because it
  doesn't run the local-only dev data.
- **Effect:** the e2e scratch database can't be seeded (global setup stops), and your own dev reseed
  (`php artisan migrate:fresh --seed`, needed for `c34ce15`) fails the same way.
- **Ask:** look the year up by id in those lookups, e.g.
  `['name' => '…', 'academic_year_id' => AcademicYear::idFor('5th')]` (or keep the code in the second array only),
  and cover the dev seed in a test.
- **Workaround:** none in the web (the backend folder is read-only here).

## F0

### 1. OpenAPI: `GET /admin/nav-badges` → `overdue_offices` is typed `string`
- **Seen:** the spec says `"overdue_offices": {"type": "string"}`; the server returns an integer
  (`DashboardService::navBadges` uses `->count()`), e.g. `"overdue_offices": 0`.
- **Ask:** type it as `integer, minimum 0` like the other counters.
- **Workaround:** the web reads badges with `Number(...)`.

### 2. OpenAPI: `GET /admin/me` → `admin` refers to the `User` schema
- **Seen:** the spec points `admin` to `#/components/schemas/User` (`name`, `email_verified_at`), but the server
  returns the Admin model: `full_name`, `role`, `is_active`, `mfa_enabled`, `mfa_confirmed_at`,
  `last_login_at`, … The login answers use yet another, shorter shape (with `role_description`).
- **Ask:** an `Admin` schema used by `/admin/login`, `/admin/login/mfa`, `/admin/me` and `/admin/admins`.
- **Workaround:** the session store reads the fields it needs defensively (`asProfile`).

### 3. Admin error messages are in English
- **Seen:** `invalid_credentials` → «Invalid credentials», `account_disabled`, `forbidden` («Your role is not allowed
  to perform this action»), `mfa_required`, `unauthenticated` («Unauthenticated.»). Validation messages are
  Arabic (Phase 12C) but these are not.
- **Ask:** Arabic messages on admin routes too (the panel shows `message` to the user).
- **Workaround:** the web translates known codes (`errors.codes.*` in `src/i18n/ar.ts`), shows the server
  message when it is Arabic, and falls back to a generic Arabic text by HTTP status.

### 4. Login answers have no single documented shape
- **Seen:** `POST /admin/login` returns one of three shapes (session / `mfa_required` challenge /
  `mfa_setup_required` restricted token) but the spec's 200 schema only describes the session one (the others
  are examples).
- **Ask:** a `oneOf` with the three shapes so the generated types cover them.
- **Workaround:** the store checks `mfa_required` / `mfa_setup_required` at runtime.

### 5. (Local dev only) unauthenticated requests without `Accept: application/json` return a 500
- **Seen:** `GET /api/admin/me` without the Accept header and without a valid token answers 500
  «Route [login] not defined» with a stack trace (APP_DEBUG). With `Accept: application/json` it answers
  401 `unauthenticated` as expected.
- **Ask:** make the API always answer JSON (e.g. `shouldRenderJsonWhen` for `api/*`), so a missing header can't
  leak a stack trace.
- **Workaround:** the web client always sends `Accept: application/json`.

## F1

### 6. OpenAPI: catalog answers are typed loosely
- **Seen:** `GET /admin/universities` → `data: string`; `GET /admin/universities/{id}` and `GET /admin/offices/{id}` →
  `array`; `GET /admin/universities/{id}/offices` → array of arrays; `GET /admin/batches` → `array`. Real answers:
  universities with `counts` and `journey`, courses with `task_definitions`, offices with `balance`/`overdue`,
  batches `{data, meta, counts}`.
- **Ask:** proper schemas for these answers.
- **Workaround:** hand-written types in `src/api/catalog.ts`.

### 7. `\DomainException` errors have generic codes and English messages
- **Seen:** «Cannot remove a task already used by a student» (409 `conflict`), «This tier is already used by a batch»
  (409), «Add a course first» (409), «course_count cannot exceed…» (422 `unprocessable`), «Office commission must be
  less than the price» (422). The code doesn't tell them apart and the message is English.
- **Ask:** specific codes (`task_in_use`, `tier_in_use`, `course_required`, `course_count_too_high`,
  `commission_not_below_price`) and Arabic messages.
- **Workaround:** the web validates these rules before sending and maps the exact English texts to Arabic
  (`KNOWN_MESSAGES` in `src/lib/errorMessage.ts`).

### 8. The academic year of a course can't be changed
- **Seen:** `PUT /admin/courses/{id}` accepts only `description`, `is_active`, `tasks`; frame 14 shows the year as editable.
- **Ask:** decide whether the year may change (and accept `academic_year` if so).
- **Workaround:** year shown read-only when editing.

### 9. The journey has no activation count
- **Seen:** frame 04 shows «١٬٠٣١ تفعيل» under step 7; the journey only says `done`.
- **Ask (optional):** add per-step counts to `journey` (activations, waiting batch codes).
- **Workaround:** the web sums `activated.count` from the university's batches and finds the waiting batch codes there.

## F2

### 10. OpenAPI: batch routes are missing request and response schemas
- **Seen:** `POST /admin/batches/preview` and `POST /admin/batches` declare no request body; `GET /admin/batches`
  and `GET /admin/batches/{id}` are typed as bare arrays.
- **Ask:** request bodies `{university_id, tier_id, quantity}` and the real response shapes (list with `counts`,
  detail with `stages`, preview with `warnings`, export with `download_url`, disable with the prepaid hint).
- **Workaround:** hand-written types in `src/api/batches.ts`; the two POST calls are cast.

### 11. Running a second backend for tests needs env overrides only (no change requested)
- The e2e tests run the backend a second time against a scratch database by setting `DB_DATABASE`,
  `LARAVEL_STORAGE_PATH`, `LARGE_BATCH_THRESHOLD`, `QUEUE_CONNECTION` in the environment of `php -S`
  (with `-d variables_order=EGPCS`, otherwise Laravel doesn't see `LARAVEL_STORAGE_PATH`). Noted here in case
  the backend team wants an official `.env.testing`/`e2e` profile.

## F3

### 12. Verification detail: the document's type (image or PDF) is not returned
- **Seen:** `document.type` is the document kind (`university_card`), not the file type. The signed route answers images
  inline and forces anything else to download, so the panel can't know beforehand whether it can show the file.
- **Ask:** add `document.mime` (or `is_image`).
- **Workaround:** the panel tries a plain `<img>`; if it fails it offers the download link and «طلب رابط جديد».

### 13. Fraud alerts: English free-text details and no structured subject
- **Seen:** `details` is an English sentence («Device … frozen until … after 5 failed activations.»); the alert has a
  `subject` and `student_id` in the database but the API doesn't return them.
- **Ask:** return `student {id, full_name}`, `device_id` / `serial` (the subject), and the counts, so the panel can write
  Arabic text and link to the student and the log; or an Arabic `details`.
- **Workaround:** Arabic title per `type`; the English text shown as a muted «تفاصيل النظام» line.

### 14. `GET /admin/activation-attempts?success=` rejects `true` / `false`
- **Seen:** the spec types `success` as boolean, but Laravel's `boolean` rule accepts only `1`, `0`, `"1"`, `"0"`, so
  `?success=true` answers 422.
- **Ask:** accept `true` / `false` (e.g. `filter_var` before validating), or document `0|1`.
- **Workaround:** the web sends `1` / `0`.

### 15. Seeder uses codes the services never produce
- **Seen:** seeded attempts use `card_not_found`, `wrong_backup_code`, `device_frozen`; seeded alerts `repeated_wrong_codes`,
  `serial_scanning` with `auto_action` `device_frozen_24h`; the seeded verification uses `document_type` `university_id`.
  The real codes are `CODE_INVALID`, `RATE_LIMITED`…, `repeated_failures`, `device_frozen`…, `frozen_15m`,
  `university_card` / `registration_slip`.
- **Ask:** align the seed with config/activation.php and config/verifications.php.
- **Workaround:** unknown codes show as «سبب آخر (code)» / «تنبيه (type)»; `university_id` is shown as «بطاقة جامعية».

### 16. OpenAPI: F3 list answers are typed loosely; English review hint
- **Seen:** `GET /admin/verifications` and `GET /admin/fraud-alerts` are typed `array`; `GET /admin/activation-attempts`
  → `data: string`; `POST /admin/fraud-alerts/{id}/review` → `array`. `hint` in the verification detail is English.
- **Ask:** real schemas (`{data, meta, pending_count}`, `{data, meta, open_count}`, the attempt and alert rows); an Arabic hint.
- **Workaround:** hand-written types in `src/api/verifications.ts` and `src/api/monitoring.ts`; the Figma Arabic hint.

### 17. (Optional) Device platform in the activation log
- **Seen:** frame 55 shows «Android · 5f10»; attempts only carry `device_id`.
- **Ask (optional):** store and return the platform/model sent by the app.
- **Workaround:** the device id is shown (shortened when long).

## F4

### 18. `GET /admin/offices?overdue=&credit_owed=` reject `true` / `false`
- **Seen:** same as #14: the `boolean` rule accepts only `1`/`0`/`"1"`/`"0"`.
- **Workaround:** the web sends `1`.

### 19. OpenAPI: finance and student answers are typed loosely
- **Seen:** `POST /admin/offices/{id}/payments` → `array`; `GET /admin/offices/{id}/ledger` → `array`; `GET /admin/offices`
  and `GET /admin/students` → `data: string`.
- **Ask:** real schemas (office row with `balance`, `overdue`, `credit_owed`, `days_since_settlement`; ledger
  `{office, data, meta}`; payment `{entry, balance, overpayment}`; student rows).
- **Workaround:** hand-written types in `src/api/finance.ts` and `src/api/students.ts`.

### 20. F4 error messages are English
- **Seen:** `receipt_already_used`, `manual_credit_cap_reached`, `course_already_held`, `course_not_in_university`,
  `course_inactive`, `same_university`, `card_visibility_unchanged`, and the validation message «The adjustment amount
  cannot be zero.».
- **Ask:** Arabic messages (the panel shows `message`).
- **Workaround:** the codes are translated in `src/i18n/ar.ts`; a zero adjustment is refused before sending.

### 21. Student detail: missing context for the profile
- **Seen:** frame 43 shows «كارت المرضى: منشور · ٣ مهام» and «Android · d41f»; the detail has only `card_visibility`
  and `device_id`. For a pending student the profile can't link to the pending verification request.
- **Ask (optional):** whether the card is published to patients and the task count, the device platform, and
  `pending_verification_id`.
- **Workaround:** «ظاهر / مخفي عن المرضى», the raw device id, and «راجع وثيقته» opens the queue.

### 22. Manual-credit reasons have no labels
- **Seen:** the API lists `qr_unreadable`, `damaged_card`, `print_error` without labels.
- **Workaround:** Arabic labels from frame 43 («رمز QR لا يُقرأ»، «بطاقة تالفة»، «خطأ طباعة»).

### 23. (Optional) Grouped activations in the statement
- **Seen:** frames 37–40 show «تفعيل ٢١٢ بطاقة · حتى ٢٠٢٦/٠٩/٢٧»; the ledger returns one entry per activation, so a
  consignment office's statement grows by one row per card.
- **Ask (optional):** a grouped view (activations per day or since the last payment) or a summary block.
- **Workaround:** one row per entry, paginated.

### 24. (Optional) The overdue threshold isn't exposed
- **Seen:** `finance.office_overdue_days` (30) decides «متأخر», but the panel can't say «الحد ٣٠ يوماً».
- **Ask (optional):** return it (e.g. in the office answer or a settings endpoint).
- **Workaround:** the note says how long ago the last settlement was, without the threshold.

## F5

### 25. No admin endpoint exposes task photos, so their removal can't be offered
- **Seen:** `DELETE /admin/task-images/{id}` exists (reason required), but no admin answer contains task photos or their
  ids: not the student detail, not the report detail, not the dashboard.
- **Ask:** return the student's tasks with their photos (id, a short-lived signed thumbnail URL) in
  `GET /admin/students/{id}` (and/or the report's booking task in `GET /admin/reports/{id}`).
- **Workaround:** no removal UI (ids are never invented). It will be added where the photos appear once exposed.

### 26. Dashboard «needs action»: English labels, API paths as targets, aggregated items
- **Seen:** `needs_action[].label` is English and `target` is an API path (`/api/admin/batches?filter=…`). Frames 01/02 show
  one row per batch (with its code and university), the report's type and parties, and the overdue office's name.
- **Ask:** Arabic labels (or rely on `key` only), and optional detail per item (batch codes, the first report, the office).
- **Workaround:** one row per `key` with its count, Arabic text and page targets mapped in the web (`src/lib/dashboard.ts`).

### 27. Role descriptions are English
- **Seen:** `role_description` («Full access: setup…») in `GET /admin/admins`; frame 61 shows short Arabic descriptions.
- **Ask:** Arabic descriptions.
- **Workaround:** the frame's Arabic text per role; the API's English text as the tooltip.

### 28. F5 error messages are English
- **Seen:** `report_closed`, `cannot_change_own_access`, `last_super_admin`, `cannot_reset_own_mfa`,
  `current_password_incorrect`, `password_unchanged`.
- **Ask:** Arabic messages.
- **Workaround:** translated by code in `src/i18n/ar.ts`.

### 29. OpenAPI: F5 answers are typed loosely
- **Seen:** `GET /admin/patients` and `GET /admin/reports` → `data: string` (no `open_count`); `GET /admin/reports/{id}`,
  `POST /admin/reports/{id}/actions` and `GET /admin/dashboard` are typed as bare arrays or loose objects;
  `GET /admin/admins` rows refer to `User`.
- **Ask:** real schemas (patient row with `monthly_cancellations`, report list/detail with `actions`, dashboard).
- **Workaround:** hand-written types in `src/api/patients.ts` and `src/api/admins.ts`.

### 30. (Optional) Patient list: last booking without the student
- **Seen:** frame 58 shows «مقبول · أحمد خالد الحسن»; the list has only `last_booking_status`. There are no filters besides `q`.
- **Ask (optional):** the last booking's student name; filters (blocked, has alerts) if wanted.
- **Workaround:** the status only; search only.

### 31. (Optional) Dashboard journey: no batch codes
- **Seen:** frame 01 shows «بانتظارها B-1045» under «الطباعة»; the dashboard's `journey.selected` has counts but no batches.
- **Ask (optional):** the waiting batch code per step (like #9).
- **Workaround:** «—» under printing and delivery on Home (the university page still shows the codes).

### 32. (Information) `last_super_admin` is only reachable through a race
- **Seen:** the caller of `PATCH /admin/admins/{id}` is itself an active super admin, so another active super admin always
  exists unless two super admins demote each other at the same instant (the rows are locked, so the second one gets 409).
- **No change requested.** The web explains the 409; the e2e test simulates it.
