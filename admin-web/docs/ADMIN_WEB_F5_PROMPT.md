# Phase F5: patients and reports, panel users, account, task-photo removal, and the Home dashboard (admin web console)

If this is a NEW session, first do the RESUME section of docs/ADMIN_WEB_F3_PROMPT.md (read the standing docs, `git log` and `git status`, and the environment facts listed there), then continue here. The standing rules of docs/ADMIN_WEB_PROMPT.md apply in full. F4 is approved with decisions #69-84. Same environment rules as before: don't touch anything under ../backend, never run `migrate:fresh` yourself (tell me when a reseed is needed), don't call the Figma MCP (PNG source: docs/screenshots/screens/), icons are lucide vectors, e2e runs on the scratch database through Chrome (E2E_CHANNEL=chrome), and leave no server of yours running (the PHP server on :8000 is mine).

## Housekeeping
- If docs/openapi.json changed (the backend may have been fixed), run `npm run api:types` and replace hand-written types where the matching items in docs/backend_requests.md are now fixed; keep all tests green.

## PHASE F5
Use docs/design_inventory.md for the frames. Build the states the design doesn't draw (loading, empty, error, 403/404/409/422/429, validation errors under fields, confirmations) conventionally from the tokens and record them in docs/design_questions.md. **Privacy rule for this phase:** patient names, phones, medical conditions and report texts are sensitive. Search text stays in component state, never in the page URL (status and similar filters may live in the URL); never log them; screenshots must be masked or use test data only.

### 1. Patients (all roles can read)
- `GET /patients/stats`: four stat cards (registered patients, active bookings, expired in the last 7 days, open reports).
- `GET /patients`: paginated table with name, city, medical alerts (condition names), last booking status, and the cancellations as x/3 (red when `cancellation_limit_reached`). Search by name; filters as the API allows.
- Hard rule: there is NO UI anywhere that cancels, deletes or edits a booking; bookings appear read-only (status and summary only).

### 2. Reports (all roles can read and act)
- `GET /reports`: list (type, patient, student, time since, open/closed), status filter (open/closed), `open_count`, pagination. `GET /reports/{id}`: drawer with the patient, the student (link to the student profile), a read-only booking summary, the note, and the action history with admin names.
- `POST /reports/{id}/actions` with WARN (warn the student; the report stays open), HIDE_CARD (hide the student's card from patients and close the report) and CLOSE. Each action asks for confirmation. A 409 `report_closed` is explained and the drawer refreshes; once closed, show no action buttons. After an action refresh the list, `open_count` and the nav badges. Notifications to the parties are a later backend hook: say nothing about them in the UI.

### 3. Panel users (super admin only; the menu item is hidden for other roles)
- `GET /admins`: name, email, role with its plain-language description (from the API), active state, last login, and MFA status.
- Create (`POST /admins`): full name, email, role, password (minimum 12 characters; validate on the client too; show it only while typing, never display it afterwards). A 422 for a duplicate email shows under the field.
- Update (`PATCH /admins/{id}`): change role, activate/deactivate, rename. Confirmations for role changes and deactivation (deactivating also signs the person out everywhere: say so). Your own row is read-only (403 `cannot_change_own_access` is still handled), and a 409 `last_super_admin` is explained clearly.
- If the API has an endpoint for a super admin to reset another admin's MFA (see docs/mfa.md and openapi), add it with a required reason and a strong confirmation; if not, list it in docs/backend_requests.md.

### 4. Account (all roles)
- A "my account" page or modal reachable from the sidebar: change password (`POST /me/password`: current password, new password of at least 12 characters, confirmation). On success explain that other sessions were signed out and this one stays valid. Handle 422 and the login throttle 429 (`retry_after`).

### 5. Task-photo removal
- `DELETE /admin/task-images/{id}` with a required reason (all roles). Check which admin endpoint exposes task photos (their ids and URLs), for example in a student's profile, a report or somewhere else. Build the removal UI only where the API actually exposes the photos; do NOT invent ids or add fetches that don't exist. If no admin endpoint exposes them, record that in docs/backend_requests.md, add no UI, and say so in the report. When built: a confirmation dialog, a required reason, a 404 handled, and the list refreshes after removal.

### 6. Home dashboard (build it last, frames 01 and 02)
- Data: `GET /dashboard` and `GET /nav-badges` (all roles). Prefer one dashboard request per view, with `university_id` for the journey card.
- Four stat cards: activations this month, total owed by offices (show the net figure as a smaller secondary line), verified students, activation rate (a percentage; show "—" when there are no cards).
- "Needs action" list: each item has its icon, title, count and a button that opens the right page or filter; items with a zero count are omitted; when the whole list is empty show «لا شيء معلّق». Items whose page the current role cannot open are shown without the action button.
- Cards pipeline: four stages with the arrows from the frames (generated, printed, at offices, activated).
- University journey card: reuse the JourneyStepper and the shared journey logic from F1, with the university selector (each option shows k/7); default is the server's choice. Handle the completed state of frame 02 (all seven steps done, green bar), and the next-step button of each step must open the right place (courses, tiers, offices, batches, as in F1).
- The page refreshes sensibly: after the user acts elsewhere the nav badges and the dashboard queries are invalidated; no aggressive polling.

### Tests (e2e with real requests on the scratch database; clean up everything they create)
- Build the data through the real app APIs: a verified student with an activated card, a chosen course and a task, a verified patient with the medical form completed, bookings through the real booking flow, and a report filed by the patient on an accepted booking. Write a helper for this scenario if one doesn't exist.
- Patients and reports: the stats and table values match the created data; a patient cancelling three times in a month shows 3/3 and the flag; report actions WARN, HIDE_CARD (verify the student's card visibility changed, via the student profile) and CLOSE, the 409 on a closed report, and the booking staying unchanged and read-only.
- Panel users: create an admin, change the role, deactivate (the old token must then get 401), the own-row restrictions, and the last-super-admin 409; support and auditor can't see the page and get 403 from the API. Use a dedicated test admin for password and account tests so the seeded logins are never affected.
- Account: change the password of a test admin, the other session is signed out, the new password works.
- Dashboard: the four cards and the pipeline equal values computed from the data created by the test; the needs-action items and their targets; the empty state; support sees the same dashboard without forbidden actions; the journey selector.
- Unit tests for any new formatting or logic. Never commit screenshots that show real or sensitive data (the names in screenshots are test data and must be masked where the document or personal data appears).

### Same rules as before
Format, type check, lint, unit tests, e2e and the build must pass before you commit; screenshots in docs/screenshots/F5/ with COMPARISON.md; append new items to docs/backend_requests.md and new decisions to docs/design_questions.md; the report with plain-language explanations for a Flutter developer; stop after F5.

### At the end of F5 also produce
`docs/backend_requests_summary.md`: every backend request from docs/backend_requests.md grouped by severity (security or correctness, contract/OpenAPI, nice to have), each with its number, the screen that works around it, and the proposed fix. I will use it to fix the backend in a separate session.
