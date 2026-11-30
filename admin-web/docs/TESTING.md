# Testing

## Unit tests (Vitest)

```sh
npm run test:unit        # watch mode
npm run test:unit:run    # once (also part of npm run check)
```

- `src/**/__tests__/*.spec.ts`, jsdom environment, `@vue/test-utils` for components.
- Covered: the API client and error mapping, the session store, router guards, formatting and digits, serials,
  journey and dashboard logic, batch rules, verification helpers, key components (DataTable, DocumentViewer,
  wizard, …), and two guards:
  - `src/styles/__tests__/no-hardcoded-colors.spec.ts`: no color literal outside `tokens.css` (SVGs included),
    and every light token has a dark value;
  - the F3 spec checks the rejection reasons against `docs/openapi.json`.

## End-to-end tests (Playwright) on the scratch database

```sh
E2E_CHANNEL=chrome npm run test:e2e      # the installed Google Chrome (recommended)
npm run test:e2e                          # Playwright's Chromium
npm run test:e2e:mfa                      # the MFA flow with ADMIN_MFA_ENFORCED=true (scratch backend only)
npm run e2e:db:reset                      # rebuild the scratch database by hand
```

How it works (`playwright.config.ts`, `scripts/e2e-backend.mjs`):

- **Global setup** runs `migrate:fresh --seed` on the scratch MySQL database `dental_platform_e2e` only (created
  on first use with the backend's own credentials). Your dev database is never touched.
- **Two servers started by Playwright:** the backend code from `../backend` on **:8001** with environment
  overrides only (scratch DB, `LARAVEL_STORAGE_PATH=./.e2e-backend-storage`, `APP_URL=http://127.0.0.1:8001`,
  sync queue, small large-batch threshold, MFA off unless `E2E_MFA=1`), and a Vite dev server on **:5174** whose
  `/api` proxy points to :8001. A dev server you may have on :5173 / :8000 is left alone (Vite runs with
  `--bypass-lock` for that). Both are stopped when the run ends. If :8001 / :5174 are taken, set
  `E2E_API_PORT` / `E2E_WEB_PORT`.
- A small PHP router serves `/storage/task-images/*` from the scratch storage (the backend's `public/storage` link
  points at the dev storage).
- **Real requests only:** data is created through the real admin, student-app and patient-app APIs (register,
  upload a document, activate a card with a code read from the one-time CSV in memory, add a task with a
  synthetic photo, book, report…). Route mocking is used only for states the real backend can't produce on
  demand (a 500, offline, a race-only 409).
- **Order:** files run one at a time (`workers: 1`) because they share the database and the login throttle. The
  F6 and F7 specs (`f6-*`, `f7-*`) are a second project that depends on the first, so they always run last: they
  create data the earlier tests don't expect (task photos, a new academic year) and sweep every route.
- **Years:** no test hard-codes a year code. `defaultYear()` / `publicYears()` (e2e/f3-support.ts) read the
  public `GET /api/app/v1/academic-years`, as the student app does.
- **F7:** `f7-academic-years` adds a year in the UI, creates a course for it, registers and verifies a student
  with it through the real APIs (offered courses = only that year's), deactivates it (confirmation, new
  registration 422, existing student and course unaffected), and checks support / auditor are read-only (403 from
  the API). There is no delete endpoint: the year is left inactive.
- **F6 sweeps:** `f6-responsive` (every route at 1440 / 1100 / 860 / 520 / 390 px: no page-level horizontal
  overflow, ≥ 40 px targets below 860 px, layout rules), `f6-a11y` (axe-core WCAG 2.1 A/AA on every route and
  key dialogs, light and dark: zero serious/critical violations, no console warnings or errors, distinct Arabic
  titles), `f6-theme` (system default, toggle, persistence, pre-paint), `f6-task-photos` (photo removal, 404).

## Cleanup and guards

- **Global teardown** deletes from `./.e2e-backend-storage/` only: verification documents, card secrets, export
  CSVs, task photos and helper scripts. It refuses to delete anything outside that folder.
- Documents and photos used by the tests are synthetic (a 1×1 PNG, a generated gradient, a minimal PDF). No
  screenshot of a real document is committed; screenshots that could show personal data must be prefixed
  `private-` (gitignored).
- Never run `migrate:fresh` against the dev database from the tests: only the scratch database name is used.
- `forbidOnly` is on in CI; retries are 0 (a flaky test is a bug).

## Screenshots

`scripts/screenshots.mjs <phase>` (F0–F5) and `scripts/screenshots-f6.mjs` (every page, light and dark) drive the
running app. The F6 script creates its own data, so it refuses to run without `SCRATCH=1`:

```sh
node scripts/e2e-backend.mjs serve &                                   # scratch backend on :8001
VITE_DEV_API_PROXY_TARGET=http://127.0.0.1:8001 npx vite --port 5174 &
SCRATCH=1 SCREENSHOT_BASE=http://localhost:5174 E2E_CHANNEL=chrome node scripts/screenshots-f6.mjs
```

Stop both servers afterwards.

## Before a commit

`npm run check` (type check, lint with zero warnings, format check, unit tests, build) and the full e2e suite.
