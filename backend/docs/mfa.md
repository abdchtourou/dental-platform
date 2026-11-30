# Admin MFA (TOTP)

Code: `app/Services/Admin/MfaService.php`, `AdminAuthService`, middleware `admin.mfa` (`EnsureAdminMfa`),
config `config/admin.php`. Library: `pragmarx/google2fa` (RFC 6238 TOTP, 6 digits, 30-second steps).

## Who must use it

| Role | `ADMIN_MFA_ENFORCED=true` (default; every non-local environment) | `false` (local development only) |
|---|---|---|
| super_admin, auditor | mandatory | optional |
| support | optional | optional |

Locally `.env` has `ADMIN_MFA_ENFORCED=false`, so the seeded demo logins (and the Hoppscotch collection) work
with a password only. Anyone who *enables* MFA always gets the two-step login, enforced or not.

## Enrolment

1. `POST /api/admin/login` for an admin who must use MFA but hasn't set it up returns
   `{mfa_setup_required: true, token}`. That token has only the `mfa:setup` ability and lives 30 minutes:
   every route except `mfa/setup`, `mfa/confirm` and `logout` answers **403 `mfa_required`**. (The first
   super admin created from `ADMIN_EMAIL`/`ADMIN_PASSWORD` goes through this on their first login.)
2. `POST /api/admin/mfa/setup` → `{secret, otpauth_uri, digits: 6, period: 30}`. Show the URI as a QR code
   (Google Authenticator, Microsoft Authenticator, 1Password…). The secret is stored encrypted with the app key.
   Calling it again replaces the secret until it is confirmed.
3. `POST /api/admin/mfa/confirm {code}` → `{mfa_enabled: true, recovery_codes: [10 codes], token}`. The
   restricted token is revoked and a full session token is returned. **Recovery codes are shown only once**
   (stored as HMAC-SHA256); each works once.

## Login with MFA

1. `POST /api/admin/login {email, password}` → `{mfa_required: true, challenge, expires_in: 300}`. No token.
2. `POST /api/admin/login/mfa {challenge, code}` or `{challenge, recovery_code}` → `{admin, permissions, token}`.

Rules:
- The challenge is single-use and expires after 5 minutes (401 `mfa_challenge_invalid`).
- 5 wrong codes lock the challenge (401 `mfa_challenge_locked`); each wrong code answers 401
  `mfa_code_invalid` with `attempts_left`. Wrong codes also count in the login throttle (5 per minute per
  IP+email, 20 per IP → 429 `too_many_attempts`).
- Window: the previous, current and next 30-second step are accepted (clock drift).
- **Replay protection:** the last accepted time step is stored per admin under a row lock; a code is accepted
  only if its step is later. A code (and any older code) can never be used twice, even by two requests at the
  same instant (MySQL concurrency test: exactly one of 8 wins).

## Management

- `POST /api/admin/admins/{admin}/mfa/reset {reason}` (super admin, `admins.manage`): wipes the secret, recovery
  codes and pending challenges, **revokes all that admin's tokens**, audited with the reason. Not on yourself
  (403 `cannot_reset_own_mfa`). The admin enrols again at the next login.
- `DELETE /api/admin/mfa {code}`: switch off your own MFA, only when it is optional for your role
  (403 `mfa_enforced` otherwise).
- A token issued before enforcement was switched on is refused (403 `mfa_required`) for roles that require MFA
  until they enrol.

## Audit

`admin.mfa_enabled`, `admin.mfa_recovery_code_used` (with the number left), `admin.mfa_reset` (with the reason),
`admin.mfa_disabled`. Codes and secrets are never written to the audit log or to the logs (RedactSecrets).
