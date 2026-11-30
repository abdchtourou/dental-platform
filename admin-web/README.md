# وِصال · Admin Web Console

Vue 3 + TypeScript admin panel for the Laravel API in `../backend`.
Arabic, right-to-left, built from the Figma page «🖥 الأدمن · Admin» (see `docs/design_inventory.md`).

## Run it locally

Requirements: Node ≥ 22.18 (see `.nvmrc`), PHP + MySQL for the backend.

```sh
# 1. Backend (in ../backend)
php artisan migrate:fresh --seed     # local dev data (only when you want a clean database)
php artisan serve                    # http://127.0.0.1:8000

# 2. This app
npm install
npm run dev                          # http://localhost:5173  (/api is proxied to :8000)
```

Seeded local logins (password `admin12345`): `admin@dental.com` (super admin),
`auditor@dental.com`, `support@dental.com`. MFA is off locally (`ADMIN_MFA_ENFORCED=false`).

In development, `/_ui` shows every shared component with Figma mock content. The sidebar button «تبديل الوضع
الليلي» switches light / dark (the first visit follows the system setting).

## Build for production

```sh
npm ci
VITE_API_BASE_URL=/api npm run build   # → dist/ (static files; serve with an SPA fallback to index.html)
npm run preview                        # serve dist/ locally on :4173 with the /api proxy
```

Hosting, the API origin and CORS, the Content-Security-Policy and the backend production settings are in
[docs/DEPLOYMENT.md](docs/DEPLOYMENT.md).

## Regenerate the API types

When the backend changes its contract, copy its `docs/openapi.json` (generated there with
`php artisan api:spec`) into `docs/openapi.json`, then:

```sh
npm run api:types      # → src/api/schema.d.ts; the type check shows every place that must change
```

## Scripts

| Command | What it does |
|---|---|
| `npm run dev` | Dev server with the `/api` proxy |
| `npm run build` | Type check + production build into `dist/` |
| `npm run check` | Type check, lint (no warnings), format check, unit tests, build |
| `npm run test:unit` | Vitest (watch); `test:unit:run` for a single run |
| `npm run test:e2e` | Playwright on a scratch database: starts its own backend (:8001) and Vite (:5174); your dev database is never touched |
| `npm run test:e2e:mfa` | The MFA flow, on the scratch backend with `ADMIN_MFA_ENFORCED=true` (no change to the backend `.env`) |
| `npm run e2e:db:reset` | Recreate and reseed the scratch database `dental_platform_e2e` |
| `npm run api:types` | Regenerate `src/api/schema.d.ts` from `docs/openapi.json` |
| `npm run lint` / `format` | ESLint + oxlint with fixes / Prettier |

## Tests

```sh
npm run check                            # type check, lint, format check, unit tests, build
E2E_CHANNEL=chrome npm run test:e2e      # end-to-end on the scratch database (≈ 10 min)
```

Details: [docs/TESTING.md](docs/TESTING.md).

## End-to-end tests and the scratch database

`scripts/e2e-backend.mjs` runs the backend code from `../backend` a second time, against the
MySQL database `dental_platform_e2e` (created on first run with the backend's own credentials) and with its
files in `./.e2e-backend-storage/` (card secrets, export CSVs, logs; gitignored). Everything is set through
environment variables, so no backend file changes. Playwright resets that database before every run. Run
the tests with `E2E_CHANNEL=chrome` to use the installed Google Chrome.

## Configuration

Environment variables (see `.env.example`; `.env*` files are never committed):

- `VITE_API_BASE_URL`: API base URL seen by the browser (default `/api`).
- `VITE_DEV_API_PROXY_TARGET`: where the dev/preview server forwards `/api` (default `http://127.0.0.1:8000`).

## Structure

```
src/
  api/          typed client (openapi-fetch), errors, idempotency keys, generated schema
  app/          navigation, query client
  components/   ui/ (shared design-system components), domain/ (JourneyStepper, BatchSteps, CardPreview), layout/
  composables/  nav badges, countdown
  i18n/         the single Arabic locale (all UI strings)
  lib/          digits, formatting (Arabic-Indic, ل.س, Asia/Damascus), serials, error messages
  router/       routes, guards (session, MFA setup, permissions)
  stores/       Pinia: session (token, role, permissions), toasts and the theme only
  styles/       design tokens (CSS variables, light and dark) and the Tailwind theme
  views/        pages
docs/           design inventory, tokens, design questions, backend requests, screenshots
e2e/            Playwright tests
```

More: [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) (data flow, conventions, how to add a page),
[docs/ACCESSIBILITY.md](docs/ACCESSIBILITY.md), [docs/PERFORMANCE.md](docs/PERFORMANCE.md),
[docs/web_security_review.md](docs/web_security_review.md).
