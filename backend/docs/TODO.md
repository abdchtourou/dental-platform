# TODO before production

## Launch blockers

- [x] **MFA (TOTP) mandatory for super_admin and auditor** — done in Phase 12B (docs/mfa.md). Keep
      `ADMIN_MFA_ENFORCED=true` in every non-local environment.
- [ ] **The scheduler must run in production** (`* * * * * php artisan schedule:run`, or a worker running
      `schedule:work`). Without it: `cards:purge-files` (card secret/export files) and the idempotency-key
      cleanup never run, and the booking expiry job (next phase) will not expire pending bookings, so
      their seats would stay taken forever.

## Production setup

- [ ] **PHP needs the GD (or Imagick) extension**: task photos are decoded and re-encoded on upload; without it every
      photo upload fails.
- [ ] **A correct `APP_URL` per environment**: task photo links are built from it (`/storage/task-images/...`).
- [ ] **`php artisan storage:link`** on every server, so the public disk is reachable.

## Not built yet

- [x] **Arabic validation messages** — done in Phase 12C (`lang/ar/validation.php`, every API route).
- [x] **Task-photo moderation** — done in Phase 12D (`DELETE /api/admin/task-images/{id}`, every role, audited).
- [ ] **Password recovery for students and patients.** Needs a mail or SMS provider; nothing is built.
      Admin passwords are reset by a super admin in the panel.
- [ ] **Notifications.** Needs a provider decision: FCM push or SMS (or both). Events already fire with no
      listeners: `CardActivated`, `ActivationFailed`, `BookingCreated/Accepted/Rejected/Cancelled/Expired/Completed`.
- [ ] **PDF export of batches with QR codes** (CSV only today).
- [ ] **Production deployment**: server, MySQL, queue worker, scheduler, backups, monitoring, the env values in
      docs/security_review.md (FORCE_HTTPS, HSTS_ENABLED, TRUSTED_PROXIES, CORS_ALLOWED_ORIGINS, token TTLs).
- [ ] **Device trust.** `device_id` is sent by the app, so it is only a soft signal (the device freeze and
      the device fraud alerts can be dodged by sending a new id). Consider app attestation
      (Google Play Integrity / Apple App Attest) before production.

## Open product questions

- [ ] **Billing and returns of unsold or unactivated cards.** Consignment offices are billed only when a
      card is activated (as built). What happens to cards that are never sold or activated: returned,
      billed after a deadline, written off?
- [ ] **Who marks a booking DONE?** Built as: the student (`POST /bookings/{id}/complete`). Patient
      confirmation / rating is a later wave.

## Decided by the product owner (2026-11-29)

- **Academic years are data**, not an enum: table `academic_years`, managed in the panel
  (`/admin/academic-years`, super admin; no delete, deactivate instead). 4th and 5th exist; a new year needs no
  code change. Public list for the apps: `GET /api/app/v1/academic-years`.
- **A patient may cancel an ACCEPTED booking**, and it counts toward the 3 cancellations a month
  (docs/booking_rules.md, Cancellations).
- **Course completion**: a task is complete when its patient count is reached; a course is complete when ALL its
  templates have a closed task (`COURSE_COMPLETION_MODE=all_templates`, default; `added_tasks` keeps the earlier
  rule). A completed course is no longer shown to patients; the doctor's card disappears when nothing of theirs
  is bookable. docs/booking_rules.md, Course completion.
- No course types.

## Decided, revisit later

- Demotion does not sign the admin out (permissions are read live on every request).
- No four-eyes rule for super admin changes (create, promote, demote).
- Card activation deadline (`ACTIVATION_DEADLINE_DAYS`) stays off.
- Manual-entry block (10 failed manual attempts per serial in 24 h blocks manual entry for 24 h) stays as built.
- Doctors without photos stay visible, unsorted; no default city filter in the API.
- No support endpoint to reset a credit's course: a manual credit is the agreed path.
- No photo pre-approval; HIDE_CARD is the moderation lever for now.
- DONE is set by the student (patient confirmation is a later wave).
- No shorter expiry window, no rebooking cooldown, no limit on student cancellations (admins see them).
