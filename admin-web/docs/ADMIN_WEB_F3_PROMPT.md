# Resume prompt: admin web console, Phase F3 (new session)

## RESUME: do this first, before anything else
This is a NEW session. The previous session ended unexpectedly, so you have no memory of it. The standing rules of the project still apply in full: read docs/ADMIN_WEB_PROMPT.md first (stack, permissions, behaviour rules, security rules, phases F0-F6, the verification and report format).

1. Read: docs/ADMIN_WEB_PROMPT.md, docs/design_inventory.md, docs/design_tokens.md, docs/design_questions.md (all recorded decisions), docs/backend_requests.md, docs/frames_missing.md, and docs/screenshots/F1/COMPARISON.md and docs/screenshots/F2/COMPARISON.md. Run `git log --oneline` and `git status`.
2. Phases F0, F1 and F2 are finished and committed locally (F1 = 850409a, F2 = dbf720f). Check whether the working tree contains uncommitted or partial work from F3. If it does, don't discard it blindly and don't trust it blindly: review it, keep what is correct, finish it, and run every check; if something is broken or unclear, say so in the report and rebuild that part.
3. Facts established in earlier sessions that you must keep:
   - e2e tests run against a scratch database (`dental_platform_e2e`) on a second backend instance on :8001 and a Vite instance on :5174, started by Playwright; its files go to `.e2e-backend-storage/` (gitignored). Use Chrome through `E2E_CHANNEL=chrome`. The dev database and the PHP server on :8000 are mine: never run `migrate:fresh` yourself (tell me when a reseed is needed), never touch any file under ../backend (including its storage folder), and leave no server of yours running.
   - The design PNGs are in docs/screenshots/screens/ (62 frames; ignore the loose duplicate files of frames 21-24). Don't call the Figma MCP (it is limited to 6 calls per month).
   - Standing decision: icons are vectors from a maintained icon library (e.g. lucide-vue-next), not PNG crops. Replace the pixel-crop icons made in F1/F2 (print, deliver, qr, lock, trash, office and any other) with equivalent library icons at the same size and stroke, so they can be recolored for the dark theme in F6. Record it in docs/design_questions.md and delete the unused crops.
   - F2 is approved with decisions #36-53.

## PHASE F3: verification review, activation log and fraud alerts
Use docs/design_inventory.md for the frames. Build the states the design doesn't draw (pending_count badge, empty queue "كل الطلاب الجدد موثّقون", the reject-reason list, the document failing to load or expiring, a 409 on a second decision) conventionally from the tokens and record them in docs/design_questions.md. Rules:

- **Verification** (super admin and auditor only; support has no access and the menu item is hidden): the queue shows oldest first with the pending count; the detail shows the student's data and a document viewer. Each call to the detail endpoint creates an audit entry on the server, so request the detail ONLY when the reviewer opens a request: disable refetch-on-window-focus, polling and prefetching for that query, and never request document links for a list. The document link is signed, valid 5 minutes and needs no token: show it with a plain `<img>` or open it in a new tab with `rel="noopener noreferrer"`; never fetch it through the API client, never cache, store or log it, and never put it in the URL of the app. Non-image documents (PDF) are forced to download by the server: offer a download link. If the link expired or failed to load, offer a button that requests the detail again. Image zoom in a lightbox.
- **Decision:** approve, or reject with a reason chosen from the fixed list (image_unclear, name_mismatch, university_mismatch, document_expired, with Arabic labels; take the exact keys from the API/openapi). After a decision go to `next_id`, or show the empty state. A 409 (another reviewer decided first) shows a clear message and moves to the next request. Confirm before approving or rejecting.
- **Activation log** (all roles): filters success, university, device_id, date range and serial; pagination; newest first; rows link to the card lookup by serial; never show or request any code.
- **Fraud alerts:** all roles can read; super admin and auditor can review, with an optional note; handle the 409 `alert_already_reviewed`; status filter, open_count, alert details; the nav badges refresh after reviewing.

e2e tests must use real requests on the scratch database:
- Register a student and upload a tiny PNG document through the real student-app API, then review it as the admin (approve one, reject another with a reason), the 409 on a second decision, support getting 403 and no menu item, and the document viewer.
- Create fraud alerts and activation attempts by driving the real activation API (wrong codes 3 times gives `repeated_failures`, 5 freezes the device), then review an alert.
- Delete every uploaded file from the scratch storage when the tests finish, and never commit documents or screenshots that show them.

Same rules as before: format, type check, lint, unit tests, e2e and the build must pass before you commit; screenshots in docs/screenshots/F3/ with COMPARISON.md; the report with the plain-language explanations for a Flutter developer; stop after F3. Leave no server of yours running.
