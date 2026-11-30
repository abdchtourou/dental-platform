# Design inventory: Figma → routes → API → phase

Source: Figma file `Vvc2apzU37PsJ3BptELo39`, page **🖥 الأدمن · Admin** (`2:75`), section
**وِصال · لوحة التحكم (Dashboard)** (`215:3812`). Read with `get_metadata` on 2026-11-27.
The page holds **62 numbered frames** (1440 px wide, RTL, light theme only) plus one loose card.
The API contract is `docs/openapi.json` (paths below are relative to `/api`).

Every frame shows the same shell (sidebar on the right, 248 px; content area 1192 px with 32 px padding).
Frames with 900 px height are a modal, drawer or wizard drawn over a page; their route is the page underneath.

## Frames

| # | Frame (Arabic name) | Node id | Size | Route | Component / state | API endpoints | Phase |
|---|---|---|---|---|---|---|---|
| 1 | 01 · الرئيسية — جامعة قيد الإعداد | `215:3813` | 1440×1343 | /home | HomePage | GET /admin/dashboard, GET /admin/universities (journey dropdown), GET /admin/nav-badges | F5 (placeholder in F0) |
| — | Section | `215:4111` | 410×591 | — | Loose «جاهزية الجامعات» card next to the frames (alternative home widget, see notes) | GET /admin/universities | F5 (if used) |
| 2 | 02 · الرئيسية — جامعة جاهزة | `215:4202` | 1440×1320 | /home | HomePage (all universities operating) | GET /admin/dashboard | F5 |
| 3 | 03 · الجامعات | `215:4592` | 1440×933 | /universities | UniversitiesPage + DataTable | GET /admin/universities | F1 |
| 4 | 04 · جامعة دمشق — المقررات والمهام | `215:4812` | 1440×933 | /universities/:id/courses | UniversityPage › CoursesTab + course side card | GET /admin/universities/{id}, GET /admin/universities/{id}/courses | F1 |
| 5 | 05 · جامعة دمشق — فئات البطاقات | `215:5072` | 1440×933 | /universities/:id/tiers | UniversityPage › TiersTab | GET /admin/universities/{id}/tiers | F1 |
| 6 | 06 · جامعة دمشق — الدفعات | `215:5316` | 1440×933 | /universities/:id/batches | UniversityPage › BatchesTab (BatchesTable filtered) | GET /admin/batches?university_id= | F1 (table reused from F2) |
| 7 | 07 · جامعة دمشق — الإعدادات | `215:5604` | 1440×933 | /universities/:id/settings | UniversityPage › SettingsTab | PATCH /admin/universities/{id}, GET /admin/universities/{id}/offices | F1 |
| 8 | 08 · جامعة جديدة — بلا مقررات | `215:5845` | 1440×933 | /universities/:id/courses | CoursesTab empty state | GET /admin/universities/{id}/courses | F1 |
| 9 | 09 · جامعة جديدة — بلا فئات | `215:6042` | 1440×933 | /universities/:id/tiers | TiersTab empty state (needs a course first) | GET /admin/universities/{id}/tiers | F1 |
| 10 | 10 · جامعة جديدة — بلا دفعات | `215:6237` | 1440×933 | /universities/:id/batches | BatchesTab empty state (points to missing step) | GET /admin/batches?university_id= | F1 |
| 11 | 11 · إضافة جامعة | `215:6432` | 1440×900 | /universities (modal) | AddUniversityModal | POST /admin/universities | F1 |
| 12 | 12 · إضافة جامعة — خطأ بالبادئة | `215:6684` | 1440×900 | /universities (modal) | AddUniversityModal, prefix error state | POST /admin/universities (422 field=prefix) | F1 |
| 13 | 13 · مقرر جديد | `215:6943` | 1440×900 | /universities/:id/courses (modal) | CourseModal (create) | POST /admin/universities/{id}/courses | F1 |
| 14 | 14 · تعديل مهام مقرر | `215:7207` | 1440×900 | /universities/:id/courses (modal) | CourseModal (edit tasks) | PUT /admin/courses/{id} | F1 |
| 15 | 15 · فئة بطاقات جديدة | `215:7480` | 1440×900 | /universities/:id/tiers (modal) | TierModal (create) | POST /admin/universities/{id}/tiers | F1 |
| 16 | 16 · إضافة مكتب توزيع | `215:7744` | 1440×900 | /universities/:id/settings (modal) | AddOfficeModal | POST /admin/universities/{id}/offices | F1 |
| 17 | 17 · الدفعات — الكل | `215:8011` | 1440×933 | /batches | BatchesPage, chip «الكل» | GET /admin/batches | F2 |
| 18 | 18 · الدفعات — بانتظار الطباعة | `215:8314` | 1440×933 | /batches?filter=awaiting_print | BatchesPage, chip «بانتظار الطباعة» | GET /admin/batches?filter= | F2 |
| 19 | 19 · الدفعات — بانتظار التسليم | `215:8476` | 1440×933 | /batches?filter=awaiting_delivery | BatchesPage, chip «بانتظار التسليم» | GET /admin/batches?filter= | F2 |
| 20 | 20 · الدفعات — لدى المكاتب | `215:8661` | 1440×933 | /batches?filter=at_offices | BatchesPage, chip «لدى المكاتب» | GET /admin/batches?filter= | F2 |
| 21 | 21 · دفعة جديدة ١/٣ — الجامعة والفئة | `215:8876` | 1440×900 | /batches (wizard 1/3) | NewBatchWizard step 1: university + tier | GET /admin/universities, GET /admin/universities/{id}/tiers | F2 |
| 22 | 22 · دفعة جديدة ٢/٣ — الكمية | `215:9219` | 1440×900 | /batches (wizard 2/3) | NewBatchWizard step 2: quantity | — | F2 |
| 23 | 23 · دفعة جديدة ٣/٣ — المراجعة | `215:9558` | 1440×900 | /batches (wizard 3/3) | NewBatchWizard step 3: review (checkbox unticked) | POST /admin/batches/preview | F2 |
| 24 | 24 · دفعة جديدة ٣/٣ — جاهزة للتوليد | `215:9901` | 1440×900 | /batches (wizard 3/3) | NewBatchWizard step 3: ready to generate | POST /admin/batches (Idempotency-Key) | F2 |
| 25 | 25 · الدفعة — مولّدة: تصدير للطباعة | `215:10244` | 1440×900 | /batches/:id | BatchDrawer, generated → export | GET /admin/batches/{id}, POST /admin/batches/{id}/export, signed GET …/download | F2 |
| 26 | 26 · الدفعة — مطبوعة: التسليم لمكتب | `215:10617` | 1440×900 | /batches/:id | BatchDrawer, printed → deliver | POST /admin/batches/{id}/deliver, GET /admin/universities/{id}/offices | F2 |
| 27 | 27 · الدفعة — لدى المكتب | `215:10992` | 1440×900 | /batches/:id | BatchDrawer, delivered | POST /admin/batches/{id}/disable (confirm) | F2 |
| 28 | 28 · الدفعة — معطّلة | `215:11354` | 1440×900 | /batches/:id | BatchDrawer, disabled | GET /admin/batches/{id} | F2 |
| 29 | 29 · دفعة جديدة — أول دفعة للجامعة (قفل البادئة) | `215:11705` | 1440×900 | /batches (wizard 3/3) | NewBatchWizard: first batch, prefix-lock warning | POST /admin/batches/preview | F2 |
| 30 | 30 · الدفعة — مطبوعة ولا يوجد مكتب | `215:12055` | 1440×900 | /batches/:id | BatchDrawer, printed with no office → «أضف مكتباً» | POST /admin/universities/{id}/offices | F2 |
| 31 | 31 · جامعة جديدة — منتصف مسار التشغيل | `215:12440` | 1440×933 | /universities/:id | UniversityPage, journey mid-way | GET /admin/universities/{id} | F1 |
| 32 | 32 · البحث عن بطاقة — مستهلكة | `215:12683` | 1440×933 | /cards/lookup?q= | CardLookupPage, consumed | GET /admin/cards/{serial} | F2 |
| 33 | 33 · البحث عن بطاقة — جاهزة للتفعيل | `215:13051` | 1440×933 | /cards/lookup?q= | CardLookupPage, ready to activate | GET /admin/cards/{serial} | F2 |
| 34 | 34 · البحث عن بطاقة — غير مسلَّمة | `215:13446` | 1440×933 | /cards/lookup?q= | CardLookupPage, not yet delivered | GET /admin/cards/{serial} | F2 |
| 35 | 35 · البحث عن بطاقة — من دفعة معطّلة | `215:13832` | 1440×933 | /cards/lookup?q= | CardLookupPage, from a disabled batch | GET /admin/cards/{serial} | F2 |
| 36 | 36 · البحث عن بطاقة — غير موجودة | `215:14221` | 1440×933 | /cards/lookup?q= | CardLookupPage, not found (format hint) | GET /admin/cards/{serial} (404) | F2 |
| 37 | 37 · المكاتب — كشف حساب متأخر | `215:14342` | 1440×933 | /offices/:id | OfficesPage + ledger, overdue | GET /admin/offices, GET /admin/offices/{id}/ledger | F4 |
| 38 | 38 · المكاتب — مكتب بلا حركات | `215:14570` | 1440×933 | /offices/:id | OfficesPage, office with no entries | GET /admin/offices/{id}/ledger | F4 |
| 39 | 39 · المكاتب — تحصيل بدون مبلغ | `215:14780` | 1440×933 | /offices/:id | Collect payment form, amount missing | POST /admin/offices/{id}/payments (Idempotency-Key) | F4 |
| 40 | 40 · المكاتب — بعد تسجيل التحصيل | `215:15009` | 1440×933 | /offices/:id | After recording a payment | POST /admin/offices/{id}/payments | F4 |
| 41 | 41 · طلبات التوثيق | `215:15243` | 1440×1000 | /verifications/:id | VerificationsPage queue + review | GET /admin/verifications?status=pending, GET /admin/verifications/{id}, signed document link | F3 |
| 42 | 42 · طلبات التوثيق — رفض بدون سبب | `215:15434` | 1440×1000 | /verifications/:id | Reject without a reason (error) | POST /admin/verifications/{id}/decision | F3 |
| 43 | 43 · الطلاب والدعم — طالب موثّق | `215:15625` | 1440×933 | /students/:id | StudentsPage + profile, verified | GET /admin/students, GET /admin/students/{id} | F4 |
| 44 | 44 · الطلاب والدعم — بانتظار التوثيق | `215:15888` | 1440×933 | /students/:id | Student profile, pending verification | GET /admin/students/{id} | F4 |
| 45 | 45 · منح رصيد يدوي | `215:16133` | 1440×900 | /students/:id (modal) | ManualCreditModal | POST /admin/students/{id}/manual-credits, GET /admin/universities/{id}/courses | F4 |
| 46 | 46 · منح رصيد يدوي — بيانات ناقصة | `215:16435` | 1440×900 | /students/:id (modal) | ManualCreditModal, missing data | POST /admin/students/{id}/manual-credits (422) | F4 |
| 47 | 47 · تصحيح جامعة الطالب | `215:16744` | 1440×900 | /students/:id (modal) | ChangeUniversityModal | POST /admin/students/{id}/change-university, GET /admin/universities | F4 |
| 48 | 48 · محاكاة التفعيل — قبل المسح | `215:17037` | 1440×900 | — | Activation simulator, before scan | none (simulator does not exist) | NOT BUILT |
| 49 | 49 · محاكاة التفعيل — تم التفعيل | `215:17347` | 1440×900 | — | Activation simulator, activated | none | NOT BUILT |
| 50 | 50 · محاكاة التفعيل — حساب غير موثّق | `215:17694` | 1440×900 | — | Activation simulator, unverified account | none | NOT BUILT |
| 51 | 51 · محاكاة التفعيل — بطاقة من جامعة أخرى | `215:18045` | 1440×900 | — | Activation simulator, other university | none | NOT BUILT |
| 52 | 52 · محاكاة التفعيل — دفعة غير مسلَّمة | `215:18390` | 1440×900 | — | Activation simulator, batch not delivered | none | NOT BUILT |
| 53 | 53 · محاكاة التفعيل — بطاقة مستخدمة | `215:18735` | 1440×900 | — | Activation simulator, used card | none | NOT BUILT |
| 54 | 54 · محاكاة التفعيل — التفعيل موقوف للجامعة | `215:19080` | 1440×900 | — | Activation simulator, university paused | none | NOT BUILT |
| 55 | 55 · سجل التفعيل — الكل | `215:19425` | 1440×1032 | /activation-log | ActivationLogPage, all + fraud alert cards | GET /admin/activation-attempts, GET /admin/fraud-alerts, POST /admin/fraud-alerts/{id}/review | F3 |
| 56 | 56 · سجل التفعيل — الفاشلة | `215:19765` | 1440×933 | /activation-log?result=failed | ActivationLogPage, failed | GET /admin/activation-attempts?success=false | F3 |
| 57 | 57 · سجل التفعيل — الناجحة | `215:20057` | 1440×933 | /activation-log?result=success | ActivationLogPage, successful | GET /admin/activation-attempts?success=true | F3 |
| 58 | 58 · المرضى والبلاغات | `215:20269` | 1440×933 | /patients | PatientsPage: stats, booking rules, patients, reports | GET /admin/patients/stats, GET /admin/patients, GET /admin/reports | F5 |
| 59 | 59 · بلاغ مفتوح | `215:20544` | 1440×900 | /patients/reports/:id | ReportDrawer, open | GET /admin/reports/{id}, POST /admin/reports/{id}/actions | F5 |
| 60 | 60 · بلاغ مغلق | `215:20856` | 1440×900 | /patients/reports/:id | ReportDrawer, closed | GET /admin/reports/{id} | F5 |
| 61 | 61 · مستخدمو اللوحة | `215:21164` | 1440×933 | /admins | AdminsPage | GET /admin/admins, POST /admin/admins, PATCH /admin/admins/{id} | F5 |
| 62 | 62 · طلبات التوثيق — لا طلبات | `215:21326` | 1440×933 | /verifications | VerificationsPage, empty queue | GET /admin/verifications | F3 |

**Notes on the table**
- Batch list filters come from the API (`filter=all|awaiting_approval|awaiting_print|awaiting_delivery|at_offices`).
  The design shows four chips; the API also has `awaiting_approval` (large batches), which has no chip in the design.
- Frames 48–54 (activation simulator) are not built: the backend has no simulator (PRD 01-SIM is a staging QA tool
  and the prompt says it does not exist). The sidebar item «محاكاة تطبيق الطالب» is not built either.
- The loose card `215:4111` «جاهزية الجامعات» (readiness of every university with a progress bar) sits next to
  frame 01 and is not in any numbered frame. It looks like an alternative home widget. Decision deferred to F5
  (recorded in docs/design_questions.md).

## Frames available as PNG (2026-11-28)

All 62 numbered frames were exported by the user at 2x (2880 px wide) into
`docs/screenshots/screens/` (not `design/screens/`). Files are matched to frames by the leading
number of the file name. Frames 21–24 sit inside sub-folders (`21 · دفعة جديدة ١/…png` …) because
their names contain «/»; the three loose files `٣ — … .png` are duplicates of frames 21, 22 and 24.
The loose card `215:4111` «جاهزية الجامعات» is not a separate PNG; it is visible in frame 02.

From F1 on, the Figma MCP is not used (6 calls a month on this plan). Work comes from these PNGs,
docs/design_tokens.md and the shared components. A needed frame without a PNG goes to
docs/frames_missing.md and the phase stops.

| Frames | PNG |
|---|---|
| 01–20, 25–62 | ✓ `docs/screenshots/screens/NN · <name>.png` |
| 21–24 | ✓ inside the sub-folders described above |

## Shared shell and components (built in F0)

| Component | Best reference frame(s) | Notes |
|---|---|---|
| AppShell (sidebar, groups, badges, role chip) | 01 (`215:3814`) | Groups: نظرة عامة، الإعداد، البطاقات، المستخدمون، الرقابة. The dark-mode toggle is F6. |
| PageHeader (breadcrumb, title + pill, description, action) | 01, 04, 17 | |
| StatCard | 01, 58 | |
| DataTable (clickable rows, selected row, pagination, loading, empty) | 03, 17, 55 | |
| Tabs with counters | 04 | |
| FilterChips with counters | 17, 55 | |
| Pill (succ / err / warn / neu / brand) | 03, 17 | |
| Modal | 11, 13 | |
| Drawer (slides from the left) | 25, 59 | |
| Wizard | 21–24 | |
| JourneyStepper (7 steps + «الخطوة التالية» bar) | 01, 31 | |
| BatchSteps (4 stages) | 25 | |
| Form fields: Input, Select, Toggle, RadioCard, MoneyInput, SerialInput (LTR), error under field | 11, 12, 15, 16, 32, 39 | |
| Toast, Note (info/warn/err/ok), EmptyState with action | 36, 40, 62, 29 | |
| CardPreview (QR + scratch area) | 32 | |

## Screens with no endpoint

| Screen | Why | Decision |
|---|---|---|
| 48–54 Activation simulator | No simulator in the backend | Not built |
| Sidebar «محاكاة تطبيق الطالب» | Demo tool | Not built |
| Home «تشغيل جامعة» dropdown labels «جامعة حلب (٤/٧)» | Needs every university's progress: `GET /admin/universities` has `journey` | Uses the list endpoint |
| 58 booking-rules card | Static copy (PRD 02-PAT) | Text from Figma; values match docs/booking_rules.md |
| Loose card `215:4111` | Not a numbered screen | See notes above |

## Endpoints with no screen

| Endpoint | Planned UI | Phase |
|---|---|---|
| `POST /admin/login`, `POST /admin/login/mfa` | Login page + MFA code step (no frame) | F0 |
| `POST /admin/mfa/setup`, `POST /admin/mfa/confirm` | MFA setup page (QR, code, recovery codes shown once) (no frame) | F0 |
| `GET /admin/me` | Role chip, permission gating | F0 |
| `GET /admin/nav-badges` | Sidebar badges | F0 |
| `POST /admin/logout` | Logout button in the sidebar footer (no frame; placed under the role chip) | F0 |
| `POST /admin/logout-all` | «تسجيل الخروج من كل الأجهزة» in an account menu | F5 (with change password) |
| `POST /admin/me/password` | Change-password modal (no frame) | F5 |
| `DELETE /admin/mfa` | Turn off own MFA (only when optional for the role) | F5 (account settings) |
| `POST /admin/admins/{id}/mfa/reset` | Action on the panel-users row (with reason) | F5 |
| `PATCH /admin/admins/{id}` | Change role / deactivate (frame 61 only shows the table and «دعوة مستخدم») | F5 |
| `POST /admin/batches/{id}/approve` | Batch drawer for `pending_approval` (no frame) | F2 |
| `POST /admin/batches/{id}/retry-generation` | Batch drawer when generation failed (no frame) | F2 |
| `PUT /admin/tiers/{id}` | Edit tier (no frame, only create) | F1 |
| `PUT /admin/offices/{id}` | Edit office (no frame) | F1 / F4 |
| `DELETE /admin/universities/{id}` | No frame. Not built unless asked (destructive); listed in design_questions.md | — |
| `POST /admin/offices/{id}/adjustments` | Ledger adjustment (reverse entry) form (no frame) | F4 |
| `POST /admin/students/{id}/card-visibility` | Toggle on the student profile (no frame) | F4 |
| `DELETE /admin/task-images/{id}` | Remove a task photo (no frame; where photos are listed) | F5 |
| `GET /admin/offices/{id}` | Office header in the ledger | F4 |
| `GET /admin/academic-years`, `POST /admin/academic-years`, `PATCH /admin/academic-years/{id}` | «السنوات الدراسية» page under «الإعداد» (/academic-years; no frame): list for every role, add / edit / deactivate for the super admin; no delete. The list also feeds the course modal's year select | F7 |
| `GET /app/v1/academic-years` | Student app only (sign-up). Used by the e2e tests to pick registration years | — |
| `GET /admin/patients` (patient detail) | No patient detail frame; list only | F5 |

## States missing from the design

- **Auth:** login, wrong password, account disabled, 429 lockout with countdown, MFA code step (wrong code with
  attempts left, locked challenge, expired challenge, recovery-code entry), MFA setup (QR + secret + confirm),
  recovery codes shown once, restricted-token state (`403 mfa_required`).
- **Global:** 403 (no permission) page, 404 page, network/offline error, 500 error, session expired (401).
- **Loading:** no skeleton/spinner is drawn anywhere. F0 adds a table skeleton and a page spinner using the tokens.
- **Batches:** `pending_approval` and `generating` states (the design only shows 4 stages), generation failure
  and retry, export link expiry (15 min, one-time) and «disable and recreate» guidance, 409 on a second export.
- **Roles:** every frame shows «الدور: Super Admin». No frame shows the auditor or support view (hidden or disabled
  actions). F0 gating hides actions the role can't use.
- **Lists:** pagination is not drawn on any table. Empty states are drawn only for some screens (08–10, 36, 38, 62).
- **Toasts:** no toast frame; style taken from tokens (PRD: disappears after 3.2 s).
- **Theme:** dark theme (F6) and responsive layouts (no mobile frames) come from the PRD.

## Design vs. backend differences to watch (backend wins)

- Academic years: since the backend's product decision 2 they are data (`GET /admin/academic-years`), managed on
  the «السنوات الدراسية» page (F7). Frame 13's «الثالثة» is now possible once the super admin adds that year; the
  course modal lists the active years from the API. Nothing in the web app hard-codes a year code.
- No course types, no activation simulator.
- Roles: super_admin, auditor, support (frame 61 shows the matrix; check it against `config/admin_permissions.php` in F5).
- The PRD says the batch lifecycle is GENERATED → PRINTED → DELIVERED (→ DISABLED); the backend adds
  `pending_approval` and `generating` before it.
