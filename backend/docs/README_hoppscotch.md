# Hoppscotch collection – Dental Platform API

`docs/hoppscotch_collection.json` covers every admin, student and patient endpoint (checked against
`php artisan route:list`). It is updated at the end of every phase. Last update: **Phase 11** (the booking
cycle: patient bookings and the student inbox; rules in `docs/booking_rules.md`).

The collection is generated, not edited by hand:

```bash
python3 docs/tools/build_hoppscotch.py   # rewrites the JSON and fails if any API route has no request
```

The same API is described in OpenAPI 3.1 in `docs/openapi.json` (for the Flutter apps; see
`docs/FLUTTER_NOTES.md`). Regenerate with `php artisan api:spec` and check coverage with
`python3 docs/tools/check_openapi.py`.

## Import

1. Hoppscotch → **Collections** → **Import** → *Import from Hoppscotch* → pick `docs/hoppscotch_collection.json`.
2. Hoppscotch → **Environments** → **New environment** named `Dental local`, add the variables below, and select it.
3. Start the API: `php artisan serve` (default `http://127.0.0.1:8000`). Run `php artisan storage:link` once so
   task photo URLs open; set `APP_URL=http://127.0.0.1:8000` in `.env` so those URLs point at this server.

## Environment variables

Fill in the ones marked *you* (values are the ids created by `php artisan migrate:fresh --seed`). The others are
**set automatically** by the requests' post-request scripts; you can leave them empty.

| Variable | Value | Set by |
|---|---|---|
| `base_url` | `http://127.0.0.1:8000` | you |
| `university_id` | `1` (Damascus, prefix DM, after `migrate:fresh --seed`) | you |
| `tier_id` | `1` | you |
| `office_id` | `1` (seeded consignment office) | you |
| `verification_id` | `1` (seeded pending request) | you / *Pending queue* |
| `seed_course_id` | `1` (seeded course of university 1) | you |
| `other_university_id` | `2` (Aleppo, target of *Change university*) | you |
| `student_id` | `1` (Sara, seeded student without subscriptions) | you |
| `other_student_id` | `2` (Omar, seeded student who holds `seed_course_id`) | you |
| `report_id` | `1` (seeded open report) | you |
| `super_admin_id` | `1` (the seeded super admin, used by the *demote yourself* checks) | you |
| `admin_token` | — | *Login – super admin* |
| `auditor_token` | — | *Login – auditor* |
| `support_token` | — | *Login – support* |
| `scratch_university_id` | — | *Create university* |
| `course_id` | — | *Create course* |
| `new_tier_id` | — | *Create tier* |
| `course_id_3` | — | *Create a 3rd course for the cap demo* |
| `prepaid_office_id` | — | *Create prepaid office* |
| `batch_id` | — | *Create batch* |
| `large_batch_id` | — | *Create large batch* |
| `download_url` | — | *Export CSV* (one-time link, 15 min) |
| `document_url` | — | *Show request* (signed link, 5 min) |
| `fraud_alert_id` | — | *Fraud alerts* |
| `new_admin_id` | — | *Create panel user* |
| `new_admin_token` | — | *Login as the new user* |
| `old_serial_1`, `old_code_1`, `old_backup_1` | — | *Download CSV* in **Batches** (that batch is disabled later) |
| `app_batch_id`, `app_download_url` | — | **Student app**: *create a batch*, *export it* |
| `app_serial_1..3`, `app_code_1..3`, `app_backup_1..3` | — | **Student app**: *download the CSV once* |
| `app_student_id`, `student_token` | — | *Register student*, *Login student* |
| `app_verification_id` | — | *Upload ID document* |
| `student2_token` | — | **Student – credits…**: *Login 2nd student* (unverified) |
| `app_sub_1`, `app_sub_2` | — | *My credits* |
| `app_course_a`, `app_course_b`, `app_tpl_1`, `app_tpl_2`, `app_tpl_other` | — | *Courses I can pick* |
| `app_task_id`, `app_task_2_id`, `app_image_id` | — | *Add task A*, *Add task B with photos*, *Add photos to task A* |
| `patient_token` | — | **Patient app**: *Register patient* / *Login patient* |
| `condition_1`, `condition_2` | — | *Medical conditions* |
| `filter_city`, `filter_university_id`, `filter_treatment` | — | *Filters* |
| `doctor_id` | — | *Doctors* |
| `hidden_doctor_id`, `expired_doctor_id`, `unverified_doctor_id`, `full_doctor_id` | — | *Admin – find …* (admin student search) |
| `noform_token`, `ziad_token`, `huda_token`, `rana_patient_token` | — | **Patient bookings** / **Student bookings**: patient logins |
| `nour_token`, `yara_token`, `omar_token` | — | seeded doctor logins |
| `hidden_task_id`, `full_task_id` (+ `*_sub`) | — | *Nour / Yara – credit detail* |
| `booking_id`, `booking2_id` … `booking5_id` | — | the booking requests |

Seeded logins (local only): `admin@dental.com`, `auditor@dental.com`, `support@dental.com`, password `admin12345`.
Seeded students (local only, password `student12345`): `student@dental.com` (Sara, pending verification) and
`omar.student@dental.com` (Omar, verified, one subscription, one booking). Seeded patient: `patient@dental.com`
(`patient12345`) with two medical conditions (medical profile completed) and an open report against Omar.

Seeded doctors for the patient directory (password `student12345`), one per visibility case:

| Login | Case | Visible to patients? |
|---|---|---|
| `doctor.visible@dental.com` (Layla, Aleppo) | 2 open tasks with placeholder photos | yes |
| `omar.student@dental.com` (Omar, Damascus) | 1 open task, 1 of 3 seats taken | yes |
| `doctor.expired@dental.com` (Rami) | subscription expired | no |
| `doctor.hidden@dental.com` (Nour) | `card_visibility = false` | no |
| `doctor.unverified@dental.com` (Khaled) | pending verification | no |
| `doctor.full@dental.com` (Yara) | only task has every seat taken | no |

Seeded bookings (patients' password `patient12345`, all with the medical form completed):

| Patient | Bookings |
|---|---|
| `patient@dental.com` (Huda) | accepted on Omar's task, with an open report |
| `patient.sami@dental.com` (Sami) | accepted on Yara's only seat; history: done, rejected, cancelled by the student, expired |
| `patient.waiting@dental.com` (Ward) | pending on Layla's task 1 (47 h left) |
| `patient.mona@dental.com` (Mona) | pending on Layla's task 2, **expires 10 minutes after seeding** |
| `patient.cancels@dental.com` (Rana) | 2 of her own cancellations this month: one more blocks her until the 1st |

## How to use it

- Start with the **Auth** folder: the three login requests store the three tokens.
- On a fresh database (`php artisan migrate:fresh --seed`) the folders can be run **top to bottom**:
  each request's test script checks the expected HTTP status, and requests marked **✗** are the expected
  failures (403 wrong role, 409 conflict, 422 validation, 410 link already used).
- Requests that need another role use `<<auditor_token>>` or `<<support_token>>` in their Auth tab.
- **Download CSV** and **Open document** use signed links and send **no** token on purpose: the
  signature in the URL is the credential. Hoppscotch shows the CSV as text; for real use open the
  link in a browser. The CSV download works **once**.
- The *Idempotency-Key* requests are sent twice on purpose: the second one returns the first response
  (header `Idempotent-Replayed: true`) without doing anything again.
- *Reject with reason* is meant for a request that is still pending. On the seeded request (already
  approved by the previous step) it returns 409.
- **Students** shows support's cap: manual credits #1 and #2 as support succeed, #3 is refused
  (`manual_credit_cap_reached`), and the auditor can then grant it (no cap). *Change university* moves
  Sara to Aleppo and puts her 3 subscriptions on hold (`held_count: 3`).
- **Patients & Reports**: WARN keeps the report open; HIDE_CARD hides Omar's card and closes it; any
  further action returns 409 `report_closed`. *Show the card again* undoes the hide (auditor/super admin).
  No admin request can cancel, delete or edit a booking.
- **Panel users** works on its own test account (`nour@dental.com`) so the seeded logins keep working:
  it creates the user, logs in as them, changes *their* password, changes their role and finally
  deactivates them (their token then returns 401).
- *Last super admin* (409 `last_super_admin`) cannot be triggered by a single request: the caller is
  always an active super admin who may not change themselves, so at least one remains. It protects
  against two super admins demoting each other at the same moment; the automated tests cover it.

## Student app folder

Runs the real product flow: the admin prepares a batch for the seeded consignment office, a new student
(`lina@dental.com`) registers, uploads an ID document, gets approved, activates card 1 by QR and card 2
by backup code, then hits every failure (used card, wrong code, unknown serial, disabled batch,
missing field) and finally the 5-failure freeze (`RATE_LIMITED`, 429, `retry_after`).

- **Upload requests are multipart:** in Hoppscotch open the request, *Body* → the `document` field →
  choose an image (JPEG/PNG/WebP) or PDF under 5 MB. A collection file can't carry the file itself.
- The CSV download scripts store **real card codes** in your environment (`app_code_*`,
  `app_backup_*`). Fine for local development; never use this collection against production.
- The QR payload format the app parses is documented in `docs/card_qr_format.md`.
- Logins are throttled: 5 failed attempts per minute per email + IP (429 `too_many_attempts`).

## Student – credits, courses, tasks folder

Continues with Lina (verified, two unassigned card credits from the **Student app** folder). A second
student (`rana@dental.com`) stays unverified and gets 403 `not_verified`. Lina picks a course with credit 1
(irreversible), is refused a second course on it and the same course on credit 2, adds task A, edits it,
adds and removes a photo, adds task B with photos and deletes it, and gets 404 on Omar's records.
Task A stays open, so Lina shows up in the patient directory.

- 409 `task_has_bookings` (deleting a task that has a booking) can't be shown yet: patients can't book
  until the next phase. The automated tests cover it.

## Patient app folder

A new patient (`maha@dental.com`) registers and logs in, reads the condition list, is refused three bad
medical forms, completes the form (`medical_profile_completed: true`), reads the filters, lists doctors
(plain, by city, university, treatment, name), opens a doctor, and gets 404 for each hidden seeded doctor
(looked up with the admin student search). Last, student and patient tokens are swapped: 401 both ways.

## Patient bookings folder

Maha (from **Patient app**) books Lina's task A with an `Idempotency-Key` (the repeat is replayed, not
booked twice), then hits the failures: no medical form (a new patient), a second active booking, a hidden
doctor's task (404, looked up through Nour's own login), a full task (409, Yara's), another patient's booking
(404, Huda) and a missing cancellation reason.

## Student bookings folder

Lina works her inbox: Omar gets 404 on her booking, invalid transitions get 409 `invalid_booking_state`,
she accepts (both phones appear), the patient reports, she completes. Then three more chains: book → reject;
book → patient cancels; book → accept → the student cancels (does not count against the patient). Finally
Rana (2 cancellations seeded) books and cancels a 3rd time and is blocked (403 `booking_blocked`), and the
admin screens show the same 3/3.

- Expiry (48 h) can't be shown in a run; the automated tests and the curl smoke test cover it
  (`php artisan bookings:expire`, scheduled every minute).
- The doctor's and the patient's phones are `null` until the booking is accepted.

## Admin MFA folder (MFA is OFF locally)

The local `.env` has `ADMIN_MFA_ENFORCED=false`, so the seeded admins log in with a password only and the whole
collection runs without an authenticator app. The folder shows the MFA endpoints and their failures (wrong code,
unknown challenge, missing reason, wrong role) and resets the MFA of the test admin created in **Panel users**.
To try the real two-step login, confirm MFA with a code from an authenticator app; see `docs/mfa.md`.

## Sessions folder

Runs last, on throwaway tokens: for each app, three logins, *logout* revokes one token, *logout-all* revokes the
rest (401 afterwards). Tokens expire on their own: admins 12 hours, app users 30 days.

## Requests that need a file picked by hand

A collection file can't carry files. Before running these, open the request → *Body* → the file field:

| Request | Field | What to pick |
|---|---|---|
| **Student app** → *Upload ID document* (and the two ✗ 409 re-uploads) | `document` | JPEG/PNG/WebP or PDF, max 5 MB |
| **Student – credits…** → *Add task B with photos* | `images[]` | 1–5 JPEG/PNG/WebP, max 3 MB each |
| **Student – credits…** → *Add photos to task A* | `images[]` | 1–5 JPEG/PNG/WebP, max 3 MB each |

Task photos are re-encoded on upload (metadata such as GPS position removed, longest side at most 1600 px)
and served publicly under random names from `/storage/task-images/…`.

## Error format

Every error is `{ "code": "...", "message": "...", "field": "..." }` (`field` only when one input is at fault).
Validation errors also carry Laravel's `errors` object. Student and patient app errors carry an Arabic
`message`. Another user's record is always 404 `not_found` (never 403), so ids can't be probed.
