# Architecture

Vue 3 single-page app (Composition API, `<script setup lang="ts">`, TypeScript strict), built by Vite, Arabic
and right-to-left only. It talks to one backend, the Laravel API, through a typed client generated from
`docs/openapi.json`.

## Folder structure

```
index.html              <html lang="ar" dir="rtl">, loads /theme-init.js (theme before first paint), then the app
public/                 favicon, theme-init.js (copied as is)
src/
  main.ts               creates the app: Pinia, router, vue-i18n, TanStack Query, fonts, styles
  App.vue               shell vs bare layout (sign-in pages), toast host
  api/
    schema.d.ts         GENERATED from docs/openapi.json (npm run api:types). Never edit by hand
    client.ts           openapi-fetch client, auth middleware (token, 401 → sign-in, 403 mfa_required → setup),
                        unwrap() → data or ApiError, `Schemas` = every response type
    errors.ts           ApiError {status, code, message, field, fieldErrors, retryAfter}
    idempotency.ts      one Idempotency-Key per form submission
    catalog.ts …        one module per area: query keys + typed calls (no casts; types = Schemas[...])
  app/                  navigation (menu groups, permissions, badges), query client (staleness after mutations)
  components/
    ui/                 design-system pieces from the PRD (AppButton, DataTable, AppModal, AppDrawer, Pill, …)
    domain/             JourneyStepper, BatchSteps, CardPreview, DocumentViewer, status pills
    layout/             AppShell, SideNav (menu, badges, account, theme toggle, logout), AuthLayout
  composables/          nav badges (polled every 60 s), countdowns
  i18n/ar.ts            every UI string (single `ar` locale)
  lib/                  pure helpers, unit-tested: digits, formatting (Arabic-Indic, ل.س, Asia/Damascus),
                        serials, journey, dashboard rows, error messages
  router/               routes (lazy-loaded pages), guards: session, MFA setup, `meta.permission`, page titles
  stores/               Pinia, UI/session state only: session (token, admin, permissions), toasts, theme
  styles/tokens.css     THE ONLY place colors live (light + dark sets); main.css maps them to Tailwind
  views/<area>/         pages and their modals/drawers
e2e/                    Playwright tests (real backend on a scratch database)
scripts/                e2e backend runner, screenshot scripts
docs/                   design inventory, tokens, decisions, backend requests, deployment, security, …
```

## Data flow

```
GET /admin/... ──► openapi-fetch (typed) ──► unwrap() ──► TanStack Query cache ──► page (computed) ──► components
                     ▲ auth middleware                    ▲ invalidated by mutations
user action ──► useMutation ──► POST/PATCH ──► success: toast + invalidate keys (+ nav badges, dashboard)
                                             └► error: ApiError → errorMessage() (Arabic) / fieldErrors() on fields
```

- **Server data** lives only in TanStack Query (cached by query key, refetched when invalidated). **Pinia** holds
  only what isn't server data: the session, toasts, the theme.
- **URL state:** filters and pagination that aren't personal data live in the query string (shareable, back
  button works); personal searches stay in component state.
- **Errors:** every failure is an `ApiError`. The server's Arabic `message` is shown; validation errors go under
  their fields; 401 signs out; 403 `mfa_required` goes to MFA setup; 409 explains and refreshes; 429 shows the
  wait time.
- **Theme:** `data-theme` on `<html>` switches the CSS variables; components never know the theme.

## Conventions

- Logical CSS only (`ms-`/`me-`, `ps-`/`pe-`, `start`/`end`, `text-start`): the layout mirrors itself for RTL.
- Colors: token utilities only (`bg-surface`, `text-muted`, `border-soft` …). A unit test fails on any hex /
  rgb / hsl literal outside `src/styles/tokens.css`, including SVG paint colors.
- Icons: lucide-vue-next, or the Figma SVGs painted with `currentColor`.
- Strings: `t('…')` from `src/i18n/ar.ts`; numbers through `formatNumber` / `formatMoney` (Arabic-Indic); dates
  through `lib/format` (Asia/Damascus); serials in IBM Plex Mono inside `dir="ltr"`.
- API calls only in `src/api/*`; never `fetch` a signed link; never log tokens, codes or personal data.
- Every list has loading, empty and error states; every dangerous action a confirmation.
- Accessibility: dialogs and drawers from Reka UI (focus trap, Escape, focus return); one `<h1>` per page;
  controls labelled through `FormField`; touch targets ≥ 40 px below 860 px.

## How to add a page

1. **API:** if the endpoint is new, update `docs/openapi.json` from the backend and run `npm run api:types`. Add the
   calls and query keys to the area module in `src/api/` (types from `Schemas[...]`, no casts).
2. **Strings:** add the Arabic texts under a new key in `src/i18n/ar.ts`.
3. **View:** create `src/views/<area>/<Name>View.vue` with `PageHeader` (the page `<h1>`), `useQuery` for data,
   `DataTable` / cards from `components/ui`, `LoadingState` / `ErrorState` / empty text.
4. **Route:** add it in `src/router/index.ts` with a lazy `component: () => import(...)`,
   `meta: { permission: '…', titleKey: '…' }` (the guard enforces the permission and sets the page title).
5. **Menu:** add an item to `src/app/navigation.ts` (icon, permission, optional badge key).
6. **Mutations:** `useMutation`, then invalidate the affected query keys; show a toast; map 422 field errors.
7. **Tests:** unit tests for any logic in `src/lib/`; an e2e spec in `e2e/` with real API data, per role where
   permissions differ. Add the route to `e2e/f6-routes.ts` so the overflow and accessibility sweeps cover it.
8. Run `npm run check` and the e2e suite.
