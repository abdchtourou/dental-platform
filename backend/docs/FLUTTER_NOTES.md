# Notes for the Flutter apps

The full contract is **docs/openapi.json** (OpenAPI 3.1: every route, request bodies, the main response
shapes, error responses, the three token types). Locally you can browse it at `http://127.0.0.1:8000/docs/api`
(only in the local environment). Regenerate after backend changes: `php artisan api:spec`.

## Every request

- Base URL: `https://<host>/api`. Production refuses plain HTTP (403 `https_required`).
- Headers: `Accept: application/json`, and `Authorization: Bearer <token>` on authenticated routes. Every
  `api/*` answer is JSON even if the Accept header is forgotten (never an HTML page or a redirect).
- Messages are Arabic in every area (including `unauthenticated`, `invalid_credentials`, `forbidden`,
  `not_found`, `too_many_requests`, `server_error`, which used to be English). Branch on `code`, never on
  `message`. The full list of codes with their Arabic texts is the `ErrorCode` schema in docs/openapi.json.
- Boolean query filters accept `true`/`false`/`1`/`0`.
- Lists: `?page=1&page_size=20` → `{data: [...], meta: {page, page_size, total, last_page}}`.

## Auth per app

| | Student app | Patient app |
|---|---|---|
| Sign up | `POST /student/register` → `{student, token}` | `POST /patient/register` → `{patient, token}` |
| Log in | `POST /student/login {email, password}` | `POST /patient/login {email, password}` |
| Who am I | `GET /student/me` | `GET /patient/me` |
| Log out | `POST /student/logout` (this device), `POST /student/logout-all` (every device) | `POST /patient/logout`, `/patient/logout-all` |

- Tokens last **30 days**, there is no refresh token: on **401** clear the token and show the login screen.
- Keep the token in secure storage (Keychain / Keystore), never in plain preferences.
- Emails are case-insensitive. Passwords: at least 8 characters and not the email address.
- Wrong logins: 5 per minute per email+IP, 20 per IP → 429 `too_many_attempts` with `retry_after`.
- A patient token is refused on student routes and vice versa (401).

## Student app

0. Academic years: `GET /app/v1/academic-years` (no token) → `{data: [{id, code, name_ar, sort_order}]}`, active
   years only, sorted. Build the sign-up picker from it (don't hard-code 4th/5th: admins can add years) and send
   the `code` as `academic_year`. An unknown or deactivated year: 422 `validation_failed` on `academic_year`.
   Every answer that has `academic_year` (the code) now also has `academic_year_label` (Arabic name).
   Universities: `GET /app/v1/universities` (no token) → `{data: [{id, name, city}]}`, sorted by name; send `id`
   as `university_id`.
1. Register → `eligibility_status: pending`. Upload an ID: `POST /app/v1/verification` (multipart).
   Until an admin approves, credits, courses, tasks and bookings answer **403 `not_verified`**. Poll
   `GET /app/v1/verification` (no push notifications yet).
2. Activate a card: `POST /app/v1/activations`. Web launch flow: `{code, method: "manual", device_id, course_id}`: the
   secret code alone finds the card and opens that course; a card for several courses leaves the rest as credits.
   Sign-up (student and patient) takes an optional `heard_from`: class_group, friend, social_media, university, other.
3. Credits: `GET /app/v1/subscriptions` (`state`: unassigned, active, held, expired, completed). Pick a course
   once (irreversible): `POST /app/v1/subscriptions/{id}/course`. The courses offered are those of the student's
   university and academic year.
   - **completed** (default rule): every task template of the course has a task and every task reached its
     patient count. Show the templates still missing (`available_templates`) so the student knows what is
     left. A completed course is no longer shown to patients; it goes back to active if a booking is cancelled
     and a task reopens (or an admin adds a template).
4. Tasks: `POST /app/v1/subscriptions/{id}/tasks` (multipart), edit, delete, add or remove photos.
5. Bookings inbox: `GET /app/v1/bookings` (counts per status in `meta.counts`), accept, reject (reason),
   cancel an accepted booking (reason), complete (accepted → done).

### QR payload (card activation)

The QR under the scratch layer contains `v1:<serial>:<activation_code>` (docs/card_qr_format.md).

- Scanned: split on `:`, check the `v1` prefix, send `{serial, code: <activation_code>, method: "qr", device_id}`.
- Typed by hand: `{serial, code: <backup code printed on the card>, method: "manual", device_id}`.
- `device_id`: a UUID generated once per installation and kept in secure storage.
- `platform` (optional): `android` or `ios`. Send it: support sees it in the admin activation log and on the
  student profile. Any other value is a 422 `validation_failed` on `platform`.

Activation errors (`code`): `NOT_VERIFIED` 403, `CODE_INVALID` 422 (unknown serial and wrong code look the
same), `BATCH_NOT_DELIVERED` / `BATCH_DISABLED` / `UNIVERSITY_WRONG` / `PAUSED_UNIVERSITY` / `EXPIRED` 422,
`USED_ALREADY` 409, `MANUAL_ENTRY_BLOCKED` 423 (ask the student to scan the QR), `RATE_LIMITED` 429 (frozen
for `retry_after` seconds after 5 wrong codes).

## Patient app

The directory only shows doctors with at least one bookable task: completed courses and full tasks never
appear, and a doctor disappears when nothing of theirs is bookable (refresh after a 404 `task_not_found`).

1. Register, then fill the medical form: `GET /app/v1/patient/medical-conditions`, `PUT /app/v1/patient/profile`
   (`condition_ids` must be sent, `[]` means none). Booking is refused before that (422 `medical_profile_required`).
2. Browse: `GET /app/v1/patient/filters`, `GET /app/v1/patient/doctors?city=&university_id=&treatment=&q=`,
   `GET /app/v1/patient/doctors/{id}`.
3. Book: `POST /app/v1/patient/bookings {task_id}`. Send an `Idempotency-Key` header (a UUID per tap): a retry
   after a network error returns the first answer instead of failing.
4. My bookings: `GET /app/v1/patient/bookings`, cancel (reason) while pending or accepted, report an accepted or
   done booking (`type`: student_unreachable, student_no_show, inappropriate_behavior, other).
5. `meta.cancellations_this_month` / `meta.cancellation_limit` (3) / `meta.booking_blocked_until`: show a warning
   at 2; the 3rd own cancellation blocks booking until the 1st of next month (Damascus time).

## Booking states

| `status` | `status_label` | Seat | Phone shown | Actions |
|---|---|---|---|---|
| pending | بانتظار رد الطالب | held for 48 h (`seconds_left` counts down) | no | student: accept / reject; patient: cancel |
| accepted | مؤكد | held | **yes** (both sides) | student: complete / cancel; patient: cancel, report |
| done | مكتمل | held | yes | patient: report |
| rejected | مرفوض | free | no | — (`rejection_reason`) |
| cancelled | ملغى | free | no | — (`cancelled_by`: patient or student, `cancellation_reason`) |
| expired | منتهي الصلاحية | free | no | — |

When `seconds_left` reaches 0 the booking is expired even if the list still said pending: refresh. Use the
booleans `can_cancel` / `can_report` from the API rather than re-implementing the rules. A patient has at most
one active booking (pending or accepted).

## Image uploads (multipart/form-data)

| Upload | Field | Types (checked by content) | Size |
|---|---|---|---|
| ID document | `document` + `document_type` (`university_card` / `registration_slip`) | JPEG, PNG, WebP, PDF | 5 MB |
| Task photos | `images[]` (repeat the field) | JPEG, PNG, WebP | 3 MB each, 5 per task |

Compress on the device before uploading (the server re-encodes and resizes to at most 1600 px anyway, and
strips EXIF/GPS). Photo URLs are public, unguessable links: cache them freely. Uploads are limited to 30 per
10 minutes per user.

## Errors the apps must handle

| HTTP | `code` | What to do |
|---|---|---|
| 401 | `unauthenticated` | Token missing, expired (30 days) or revoked: go to login |
| 401 | `invalid_credentials` | Wrong email or password |
| 403 | `not_verified` | Student not verified yet: show the verification screen |
| 403 | `booking_blocked` | Show `blocked_until` |
| 404 | `not_found` | Record gone (or not yours): refresh the list |
| 409 | `invalid_booking_state` | The booking changed meanwhile; `status` has the current one: refresh |
| 409 | `booking_expired` | 48 h passed: refresh |
| 409 | `active_booking_exists`, `task_unavailable`, `subscription_not_usable`, `course_already_chosen`, `course_already_held`, `task_already_added`, `task_has_bookings`, `report_already_open` | Show the Arabic `message` |
| 422 | `validation_failed` | Highlight `field`; all messages are in `errors` |
| 422 | `medical_profile_required` | Open the medical form |
| 423 | `MANUAL_ENTRY_BLOCKED` | Ask to scan the QR instead |
| 429 | `too_many_requests`, `too_many_attempts`, `RATE_LIMITED` | Wait `retry_after` seconds (also the `Retry-After` header); disable the button with a countdown |
| 500 | `server_error` | Generic error, retry later |

General request limit: 120 per minute per user. Registrations: 20 per hour per network address.

## Admin panel contract (for the web console)

The admin answers are typed in docs/openapi.json (`components.schemas`, one schema per answer; a test checks the
real responses against them field by field). Changes made for the admin console, all additive:

- Login: `POST /admin/login` → `LoginResponse` = `AdminSession` | `MfaChallenge` | `MfaSetupSession`.
  `/admin/me` → `MeResponse` whose `admin` is the shared `Admin` shape (+ `mfa_confirmed_at`, `updated_at`).
  `Admin` rows gain `role_label` (Arabic role name); `role_description` is now Arabic.
- Specific error codes instead of generic ones: `course_required` (was 409 `conflict`), `tier_in_use` (409,
  was `conflict`), `task_in_use` (409, was `conflict`), `course_count_too_high` (422, with `available`, was
  `unprocessable`), `commission_not_below_price` (422, was `unprocessable`). New: `course_in_use` (409, the
  course year can't change once a subscription uses it). Some errors add context: `stage`
  (`invalid_batch_state`), `count`/`cap` (`manual_credit_cap_reached`), `serials_left`
  (`serial_space_exhausted`), `decision` (`verification_already_decided`).
- `PUT /admin/courses/{id}` accepts `academic_year` (an active academic-year code; the current year is always accepted) while no subscription uses the course.
- University journey: `counts.activations`, `journey.activations`, and per step `count` and
  `waiting_batches` (codes of the batches waiting to be printed / delivered). Same in the dashboard.
- Verification detail: `document.kind` (image | pdf | other) and `document.mime`; the `hint` is Arabic.
- Fraud alerts: `details_ar`, `student {id, full_name}`, `subject {type, value}`, `device_id`, `serial`, `meta`
  (numbers behind the text). The English `details` stays.
- Activation log: `platform`. Student detail: `published`, `tasks_count`, `tasks` (with photo `images {id, url}`
  for `DELETE /admin/task-images/{id}`), `device_platform`, `pending_verification_id`,
  `manual_credits.reasons [{key, label}]`. Report detail: `booking.task {id, task_name, images}`.
- Patients list: `last_booking_student {id, full_name}`. Offices: `overdue_after_days`.
- Dashboard `needs_action[]`: `label` is Arabic, plus `items` (the first 5 rows: batch codes, office names,
  reports, alerts, verification requests). `key` stays the identifier.
- Create endpoints (university, course, tier, office) return the full record (DB defaults included).
- Terms and the free course: `GET /admin/terms` (every role), `POST /admin/terms {name_ar, starts_on, ends_on}` and
  `PATCH /admin/terms/{id}` (super admin, permission `terms.manage`; days are `YYYY-MM-DD`, both included; terms never
  overlap; no delete). Student app: `GET /app/v1/free-course` → `{term, subscription, can_choose, can_change}` (also before
  verification) and `PUT /app/v1/free-course {course_id}`: one free course per student per term, changeable until its first
  task. It is a subscription with `source: "free"` that expires when the term ends; a new `ends_on` moves that end too.
- Academic years (product decision 2): `GET /admin/academic-years` (every role; `courses_count`,
  `students_count`), `POST /admin/academic-years {code, name_ar, sort_order?}` and
  `PATCH /admin/academic-years/{id} {name_ar?, sort_order?, is_active?}` (super admin, permission
  `academic_years.manage`). `code` is immutable (422 if sent to PATCH); there is no delete. A deactivated year
  is refused for new students and new courses (422 on `academic_year`); existing ones keep it. Courses gain
  `academic_year_id` and `academic_year_label`; students (list, detail, verification) gain `academic_year_label`.
- Course completion (product decision 4): adding or removing a template in `PUT /admin/courses/{id}` re-evaluates
  the course's subscriptions; `published` on the student detail is false when nothing of theirs is bookable.
