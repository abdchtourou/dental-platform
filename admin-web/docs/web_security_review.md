# Web security review (admin console, F6)

Scope: this repository (the browser app). The API's own review is in `../backend/docs/security_review.md`.
The server enforces every rule; the web app's job is to not leak what it handles and not open new holes.

## 1. XSS surface

- **No `v-html`, `innerHTML` or `eval`** anywhere in `src/` (checked with grep; Vue templates escape all text).
  Server texts (Arabic messages, names, report notes, fraud details) are always rendered as text.
- **URLs bound to `href` / `src`** come only from the API: the verification document link, the one-time CSV
  export link and task-photo URLs. They are used as plain `<img src>` / `<a href target="_blank"
  rel="noopener noreferrer">`. A compromised API could send a `javascript:` URL; browsers don't run
  `javascript:` from `<img src>`, and the `href`s are signed links whose scheme the server controls. Hardening
  idea (not done): accept only `https:` (and `http:` in development) before binding them.
- **CSP** (docs/DEPLOYMENT.md): `script-src 'self'` with no inline script. The pre-paint theme script is a file
  (`/theme-init.js`) for this reason. With that policy an injected `<script>` would not run.
- Third-party code at runtime: none loaded from a CDN; fonts are bundled.

## 2. The session token

- Where: in memory (Pinia) and in `sessionStorage['silah.admin.session']` so a reload of the same tab keeps
  the session. **Never `localStorage`** (it would survive closing the browser and be shared across tabs). The
  only `localStorage` key is `silah.theme` (light/dark), checked by an e2e test.
- How long: the server's token lasts 12 hours; closing the tab forgets it; logout calls `POST /admin/logout`
  (server revokes it) and clears it; any 401 clears it and returns to the sign-in page.
- MFA: the restricted «setup» token (403 `mfa_required`) is kept apart (`kind: 'mfa_setup'`) and only reaches
  the setup screen. Recovery codes are shown once and never stored.
- Never logged: there is no `console.*` call in `src/` (grep), and the API client logs nothing.
- Residual risk: any script running in the page (XSS) can read sessionStorage. The CSP and the absence of HTML
  injection are the defence; a cookie-based session (httpOnly) would need a backend change.

## 3. Signed links

| Link | Handling |
|---|---|
| Verification document (5 min, no token) | `<img>` or a new-tab download; never fetched through the API client, so it never sits in the query cache (the detail query uses `gcTime: 0`), never logged, never put in the app URL; `referrerpolicy="no-referrer"`. The detail is fetched only when a reviewer opens a request (each read is audited) |
| CSV export (one use, 15 min) | Shown once in component state; the browser downloads it directly; the UI explains expiry and what to do if it fails |
| Task photos | Public URLs by design (patients see them); shown with `no-referrer` (backend_requests #34) |

The page also sets `<meta name="referrer" content="no-referrer">`.

## 4. Personal data in URLs and logs

- **Not in URLs:** student and patient searches (names, phones, university numbers) stay in component state.
  Detail routes carry numeric ids only (`/students/12`, `/patients/7`).
- **In URLs (accepted):** filters that are not personal data: status chips, university id, office-name search,
  dates, card serial, and the activation log's device id (a pseudonymous installation id; it lets an admin share
  a filtered view).
- **One exception from the API contract:** `DELETE /admin/task-images/{id}?reason=…` puts the moderation reason
  in the query string, which access logs record (backend_requests #33).
- **Logs:** the app writes nothing to the console (the F6 accessibility sweep fails on any console warning or
  error); no devtools package is installed, and the Vue / vue-i18n devtools hooks are compiled out of production builds.

## 5. Permission gating versus server checks

- The UI reads `role` and `permissions` from `GET /admin/me` and hides menu items, routes (router guard
  `meta.permission`, 403 page) and buttons the role can't use.
- This is convenience only: every action is authorised again by the API. The e2e tests call the API directly
  with the support token and expect 403 (verification decisions, admin changes), and the UI handles a 403 on
  any action with an Arabic message (no crash, no retry loop). A 403 `mfa_required` sends the user to MFA setup.
- Dangerous actions require a confirmation (and a reason where the API wants one); idempotency keys prevent
  double batch creation and double payments.

## 6. Dependency audit (`npm audit`, 2026-11-29)

- **Production dependencies:** `npm audit --omit=dev` → **0 vulnerabilities**.
- **Development only: 5 moderate**, one chain: `@vue/test-utils` → `js-beautify` → `editorconfig` / `glob` →
  `minimatch` (ReDoS / `AbortSignal` handling in file globbing). These packages run only in unit tests on the
  developer's machine, never in the browser bundle, and never on untrusted input. `npm audit fix --force` would
  downgrade `@vue/test-utils` to 2.4.x (a breaking change); left as is, to revisit when test-utils updates
  `js-beautify`.
- Versions are pinned (`--save-exact`) and the lockfile is committed.

## 7. What I could not verify here

- The production web-server configuration (CSP, HSTS and the other headers are documented, not deployed).
- CORS between real separate origins (locally the dev proxy makes everything same-origin).
- MFA against a real authenticator app in production (tested with the scratch backend and generated TOTP codes).
- Screen-reader announcements with a real screen reader (checked by axe rules and DOM roles only).
- Browser password-manager and autofill behaviour beyond Chrome.
