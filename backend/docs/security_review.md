# Security review (Phase 12A)

Adversarial review of the whole codebase (admin panel, student app, patient app, jobs, config).
Every High and Medium finding is fixed and covered by a test; Lows are fixed or accepted with a reason.
Tests live in `tests/Feature/Security/` unless noted.

| Severity | Found | Fixed | Accepted |
|---|---|---|---|
| High | 2 | 2 | 0 |
| Medium | 11 | 11 | 0 |
| Low | 12 | 7 | 5 |

## High

**H-1 Vulnerable dependencies.** `composer audit` reported 19 advisories in 7 packages, including a critical
Laravel `TokenGuard` bypass (not our auth path: we use Sanctum, but the fix is free), high-severity DoS/XSS in
`league/commonmark` and a ReDoS in `symfony/http-foundation`. *Fix:* `composer update` within the existing
constraints (Laravel 13.24 → 13.44, Sanctum 4.3 → 4.5, Symfony/League patches). `composer audit`: clean.
Re-run it before every release.

**H-2 Bearer tokens never expired and could not be revoked by their owner.** A leaked admin token stayed valid
forever. *Fix:* every token gets `expires_at` at creation (`App\Services\Auth\TokenIssuer`): admins 12 h, app
users 30 days (`ADMIN_TOKEN_TTL_MINUTES`, `APP_TOKEN_TTL_MINUTES`); `POST /logout` and `POST /logout-all` for
admin, student and patient; expired rows pruned daily (`sanctum:prune-expired`). `SessionTest`.

## Medium

**M-1 The private disk was served over HTTP.** `filesystems.local.serve = true` registered public
`GET/PUT storage/{path}` routes over `storage/app/private` (card secrets, exports, ID documents). Signature-gated,
but nothing needs them. *Fix:* `serve => false`; the two signed admin routes stream files explicitly.
`HttpHardeningTest::test_no_private_file_or_cookie_routes_exist`.

**M-2 CORS allowed any origin** (framework default `*`). *Fix:* `config/cors.php`: origins from
`CORS_ALLOWED_ORIGINS`; empty means none outside `local`; no credentials; explicit methods/headers. Tested.

**M-3 No security headers, HTTPS or proxy policy.** *Fix:* `SecurityHeaders` middleware on every response
(nosniff, `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer`, `Permissions-Policy`, CSP `default-src 'none'`
on the API, HSTS over HTTPS when `HSTS_ENABLED`, default on in production); `EnforceHttps` refuses plain HTTP API
calls (`FORCE_HTTPS`, default on in production; 403 `https_required`); `TrustProxies` reads `TRUSTED_PROXIES`
(none by default, so `X-Forwarded-For` can't fake the IP used by rate limits). Tested.

**M-4 Account enumeration by timing at login.** Unknown emails skipped the bcrypt check, so they answered faster.
*Fix:* `TokenIssuer::passwordMatches()` always runs one hash check (dummy hash for unknown accounts); identical
status, body and headers. `LoginHardeningTest`.

**M-5 No limits on sign-ups, uploads, app traffic, signed links or password change.** *Fix:* named limiters
(`config/security.php`, env-configurable): registrations 20/h per IP (students + patients), app routes 120/min per
user, admin 300/min per user, uploads 30/10 min per user, signed links 30/min per IP, password change 5/15 min per
user. Unified 429 `{code: too_many_requests, message, retry_after}` + `Retry-After`. `ThrottleTest`;
`RouteSecurityTest` fails if an authenticated route has no limit.

**M-6 Mass-assignment surface.** No endpoint passed request data through in bulk (all writes use explicit arrays),
but `$fillable` listed `eligibility_status`, `card_visibility`, `failed_attempts`, `frozen_until`, `device_id`,
`booking_blocked_until`, `medical_profile_completed_at`, `role`, `is_active`, `mfa_enabled`, `last_login_at`.
*Fix:* removed from `$fillable` (Student, Patient, Admin); the owning services write them with `forceFill()`.
`MassAssignmentTest` sends every privileged field to register, profile, task, booking, report, admin-user and
university endpoints and proves they are ignored.

**M-7 Login/register/`me` returned whole models** (students: device id, attempt counters, internal flags). *Fix:*
explicit presenters for students, patients and admins; `GET /student/me` and `/patient/me` are controllers now.

**M-8 State confusion: accepting new patients on a dead credit.** A student could accept a pending booking after
the credit expired or was put on hold (university change). *Fix:* `accept` re-checks the subscription under the
lock: 409 `subscription_not_usable`; completing already-accepted bookings stays possible.
`BusinessLogicAbuseTest`.

**M-9 Deleting a university in use returned a raw database error (500).** Foreign keys are RESTRICT. *Fix:* the
service checks dependants under a row lock and answers 409 `university_in_use`. Tested.

**M-10 Emails were compared case-sensitively by the application** (MySQL's collation hid it; SQLite and caches
didn't). *Fix:* `NormalizeEmail` middleware (trim + lower-case before validation) and an `email` mutator on the
three user models; uniqueness and login use the normalized value. Tested for all three apps.

**M-11 Error bodies were not uniform and not guaranteed clean.** *Fix:* with `APP_DEBUG=false`, any unexpected
exception on `/api/*` answers exactly `{code: server_error, message: "Server error."}`; other HTTP errors get
fixed messages (405 `method_not_allowed`, …). A test throws an exception carrying a file path, the app key and SQL
with bindings, and checks none of it reaches the response.

## Low

| # | Finding | Status |
|---|---|---|
| L-1 | `laravel/tinker` (interactive shell) was a production dependency | Fixed: moved to `require-dev`; `composer install --no-dev` verified to contain no phpunit, tinker or pail |
| L-2 | Unused `sanctum/csrf-cookie` route | Fixed: `sanctum.routes = false` |
| L-3 | ID documents in PDF opened inline | Fixed: only JPEG/PNG/WebP inline; PDF and anything else downloaded, `nosniff`, CSP `sandbox` |
| L-4 | Role checks ran after route-model binding: 404 vs 403 revealed which ids exist to a role without access | Fixed: `admin.active` and `permission:` run before `SubstituteBindings` |
| L-5 | Tier price / commission had no upper bound | Fixed: `finance.max_amount` |
| L-6 | Patient/student registration fields without length limits (age, phone, city, note) | Fixed |
| L-7 | Log redaction covered only secret keys | Fixed: also Authorization/Cookie headers, Bearer and Sanctum token strings, URL signatures, ID-document paths, MFA secrets and recovery codes, exception messages. `LogRedactionTest` |
| L-8 | `device_id` is supplied by the app | Accepted: soft signal only (freeze is also per student); app attestation is in docs/TODO.md |
| L-9 | Task photos are public to anyone with the URL | Accepted by design: random UUID names, re-encoded without metadata; admin removal added in 12D |
| L-10 | `Booking::$fillable` contains `status` | Accepted: only `BookingService` writes bookings, under locks; no endpoint passes request data to it |
| L-11 | Admin MFA missing | Fixed in 12B (docs/mfa.md) |
| L-12 | Welcome page `/` is public | Accepted: static page, no data |

## What was checked and found sound

- **Route classification** (`RouteSecurityTest`, generated from the router): every route is authenticated or on an
  explicit public allowlist with a reason (logins, registrations, the two signed links, health, welcome); every
  authenticated route refuses the other two guards' tokens (verified on ~190 calls); every admin route names a
  known permission and blocks deactivated admins (or is self-service: me, password, logout, MFA setup); every
  permission is enforced (403) for the roles that lack it.
- **IDOR** (`IdorTest`): all 14 student/patient routes with an id answer 404 for another user's record and change
  nothing; the test fails if a new id route appears without being added.
- **Raw SQL**: every `whereRaw/selectRaw/DB::raw` uses fixed SQL with bound values (the only computed fragment
  picks `<` or `>=` from a boolean). No user-controlled sort or column names exist.
- **Foreign keys**: all RESTRICT; nothing cascades, so no request can delete a tree of records.
- **Money**: amounts are integers with explicit bounds; adjustments may be negative by design, bounded both ways.
- **Uploads**: types detected from the content (`mimetypes`), size limits, random names, no user-supplied path
  ever reaches a filesystem call, photos re-encoded so nothing executable lands on the public disk; documents and
  exports only on private disks, served by the signed routes with `nosniff`.
- **Business logic** re-read for activation (unknown serial = wrong code, freezes, locks), batches (state machine,
  one-time export, four-eyes approval), ledger (idempotent payments, bounded adjustments), manual credits (cap under
  lock), bookings (lock order, lazy expiry, monthly limit): replays are idempotent, steps can't be skipped,
  `/api/app` tokens never resolve to another table (`BusinessLogicAbuseTest`).
- **Production build**: `composer install --no-dev --optimize-autoloader`, `config:cache`, `route:cache`,
  `event:cache` all succeed; no `env()` outside config files; no closure routes.
