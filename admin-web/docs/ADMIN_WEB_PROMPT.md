# Task: build the Admin Web Console (Vue 3) for an existing Laravel API

Work PHASE BY PHASE and stop after each phase. Do everything yourself; I won't run commands by hand. Start with the design inventory and Phase F0 ONLY, then stop and wait for my approval before F1. Don't ask me questions unless you are blocked: make the most conventional choice, and write it down (docs/design_questions.md for design choices, docs/backend_requests.md for backend gaps).

## 0. Permissions and environment
- Project folder: the current directory (dental-admin-web). It already contains design/ and docs/. Never delete or overwrite them.
- The Laravel backend is at ../backend (added as an extra directory). You MAY read its code, start/stop it (`php artisan serve`), and run `php artisan migrate:fresh --seed` there (local dev only). You must NOT modify its files. If you find a bug or a missing endpoint, write it to docs/backend_requests.md and work around it.
- Seeded logins (local only, MFA off by default): admin@dental.com (super_admin), auditor@dental.com, support@dental.com, password admin12345.
- You may install Node (LTS, 20 or newer) with Homebrew if it is missing or too old, and install npm packages needed by this project. Don't touch anything outside these two folders.
- Use git in this project: `git init` if needed, a proper .gitignore (node_modules, dist, .env*, test reports, screenshots of private data), local commits only, NEVER push, no remotes. Commit at the end of each phase and only when lint, type check, unit tests, e2e tests and the build all pass with no warnings.

## 1. Sources (read these first)
1. **Design: Figma via the Figma MCP server (connected).** design/figma_links.md contains ONE link: the whole admin page (62 screens, each 1440 px wide, RTL, light theme). Do not ask me for per-screen links.
2. docs/openapi.json: the API contract (paths, schemas, errors, security). It wins over the PRD on endpoint paths and names.
3. docs/PRD-silah.pdf: behavior, screens, components, copy. Known differences from the real backend (the backend wins): academic years are only 4th and 5th (the PRD says 3/4/5); roles are super_admin, auditor and support; there is no course-types concept; the QA activation simulator does not exist.
4. docs/mfa.md: the two-step admin login flow. Also read docs/FLUTTER_NOTES.md, docs/booking_rules.md and docs/card_qr_format.md if present, and the backend's docs/ folder for anything relevant.

## 2. Design rules (Figma)
- First write docs/design_inventory.md: use get_metadata on the page to list all 62 frames (number, Arabic name, node id). Map each frame to a route/component, the API endpoints it needs, and the phase (F0-F5) that builds it. List screens with no endpoint, endpoints with no screen, and states missing from the design.
- Extract the design tokens once from the Figma variables and styles (colors, typography, spacing, radii, shadow). Write them to docs/design_tokens.md and to the Tailwind / CSS-variable theme. Cross-check with the PRD section 7 table; they should agree (brand #315778, accent #DD4728, text #0B2239, Tajawal + IBM Plex Mono). Report any disagreement; Figma wins.
- Per phase, read ONLY the frames that phase needs, one frame at a time (get_design_context and get_screenshot per frame; use sub-nodes when the output is large or gets truncated). Never guess from a truncated response: re-fetch the missing part.
- Figma's reference code is React-flavored and a starting point only: translate it into Vue single-file components, reuse the shared components, and don't copy absolute positioning or hardcoded pixel values.
- Arabic text: take the strings from Figma and verify in the browser that they render in the correct direction and match the frames (terminal output may show Arabic reversed; that is a display issue, not the data). Keep all strings in ONE place (vue-i18n with a single `ar` locale). Numbers use Arabic-Indic digits as in the frames; inputs accept both Arabic-Indic and Latin digits; currency "ل.س"; show timestamps in Asia/Damascus (the API sends UTC).
- Frames contain mock content: it is not data. Do NOT build the sidebar item that simulates the student app. The role chip shows the real role from GET /admin/me; nav badges come from GET /nav-badges.
- Theme: the Figma frames show only the light theme. Build everything in light first, with all colors as CSS variables so a dark theme can be added without touching components. Implement the dark theme and the sidebar toggle in the LAST phase (F6) using the PRD's dark token values (persist the choice), and record it as an assumption in docs/design_questions.md.
- Responsive: there are no mobile frames. Implement the responsive behavior from the PRD (sections 3 and 7: breakpoints, the sidebar becoming a horizontal bar on small screens, the stat grid collapsing) and record it as an assumption.
- Visual check every phase: screenshot the running app at 1440 px and compare it with get_screenshot of the matching frame. List and fix visible differences (spacing, color, type, RTL alignment), and report what you can't match.
- If Figma calls fail or hit a usage limit, say so and stop; never invent a design.

## 3. Stack
- Vue 3 with the Composition API (`<script setup lang="ts">`), TypeScript in strict mode, Vite, Vue Router, Pinia (only for auth/session and UI state; server data goes through TanStack Vue Query), Tailwind with logical properties (ms-/me-/ps-/pe-, start/end) for RTL, and accessible headless primitives for Modal, Drawer, Tabs and Select (shadcn-vue / Reka UI).
- Typed API client generated from docs/openapi.json with openapi-typescript + openapi-fetch; add an npm script to regenerate it. Fonts: Tajawal (UI) and IBM Plex Mono (serials, rendered LTR inside Arabic text), bundled locally.
- Tests: Vitest + @vue/test-utils for logic and components, Playwright for end-to-end against the real seeded local backend. Quality: ESLint (eslint-plugin-vue), Prettier, `vue-tsc` type check. All run in the per-phase checks.
- Scaffolding: use the official create-vue tool non-interactively. This folder already contains design/ and docs/ and they must NOT be removed: scaffold into a temporary folder, then move the generated files into the project root. Pin dependency versions, commit the lockfile, add .nvmrc or `engines`. Configure the Vite dev proxy (/api -> http://127.0.0.1:8000) so no CORS setup is needed. Backend base URL via env only.
- Accessibility: full keyboard operation, focus trap in modals/drawers, aria roles for dialogs/tabs/progress, WCAG AA contrast, prefers-reduced-motion.

## 4. Behavior rules
- **Auth:** Bearer tokens that expire after 12 hours. Keep the token in memory plus sessionStorage (never localStorage); clear it on logout (call the logout endpoint) and on any 401 redirect to login. Implement the two-step MFA login and the restricted-token setup state (403 `mfa_required` routes the user to MFA setup) exactly as docs/mfa.md says, even though MFA is off locally (test it by turning ADMIN_MFA_ENFORCED on in the backend .env only for a test run, then restore it).
- **Permissions:** read the role and permissions from GET /admin/me; hide or disable UI the user can't use. The server still enforces everything; handle 403 gracefully anyway.
- **Errors:** the API returns {code, message, field?}. Validation errors map to form fields; show the Arabic `message`. Handle 409, 422, 429 (show retry_after) and network failures consistently; every screen has loading, empty and error states. Lists use {data, meta} pagination.
- **Idempotency:** send an Idempotency-Key header when creating batches and recording office payments (generate the key once per form submission and reuse it on retries and double clicks).
- **Signed links** (CSV export download, verification document): they work without the token; open them directly in the browser, never fetch them through the API client, never cache or log them. The CSV link is one-time and valid 15 minutes: the UI must say so, and explain that if the download fails the batch must be disabled and recreated. Re-request the document link when it expires (5 minutes).
- **Hard rule:** never build any UI that cancels, deletes or edits a booking.
- **Security:** no `v-html`, never log tokens, card codes or personal data, no secrets in the repo, run `npm audit` and report findings.
- **Dangerous actions** (disable batch, change university, deactivate an admin, etc.) need a confirmation dialog as in the PRD, and send `confirm: true` or a reason where the API requires it.

## 5. Phases (stop after each; run lint + type check + unit tests + e2e + build; commit locally)
- **F0 Foundation:** project setup, design tokens and theme, shared components from the PRD section 7 (AppShell, PageHeader, StatCard, DataTable, Modal, Drawer, Wizard, Tabs, Pill, FilterChips, form fields including MoneyInput and the LTR SerialInput, Toast, EmptyState, JourneyStepper, BatchSteps, CardPreview), routing with guards, login with MFA, permission gating, nav badges, error handling. The home page is only a placeholder in F0.
- **F1 Setup:** universities list and detail with the 7-step journey, courses and tasks, card tiers, offices.
- **F2 Batches and cards:** list with filters, the 3-step wizard (preview, confirmation checkbox, generate), batch drawer with stages, approve, export, deliver, disable, card lookup.
- **F3:** verification queue and document review, activation log, fraud alerts.
- **F4:** office finance (balance, overdue, credit owed, ledger, payments, adjustments) and students (profile, manual credit, change university, card visibility).
- **F5:** patients and reports, panel users, change password, task-photo removal, and the Home dashboard (built last because it aggregates every module).
- **F6:** the dark theme and the sidebar toggle, then a final accessibility and responsive pass.

## 6. Verify it yourself at each phase
- Vitest unit tests for logic and key components. Playwright e2e tests against the real seeded local backend for the main flows of the phase, with each of the three seeded roles where permissions differ.
- The visual comparison described in section 2, with screenshots saved under docs/screenshots/<phase>/ (don't commit screenshots that contain private data).
- A smoke test of the phase's flows, including permission gating and error states (401, 403, 409, 422, 429).
- Start the backend yourself when needed and leave it as you found it; finish each phase by running `php artisan migrate:fresh --seed` in the backend so my dev data is clean again.

## 7. Report after each phase
What was built; screenshot paths; test, lint, type check and build results; differences from the design; docs/backend_requests.md entries; assumptions; what comes next. Also include a plain-language explanation, for someone who knows Flutter but not web development, of each web-specific concept you used in that phase (for example: RTL with logical properties, the dev proxy, why the token isn't in localStorage, TanStack Query vs Pinia). At the end of F0 also tell me exactly which commands to run and which URL to open so I can review the app myself.
