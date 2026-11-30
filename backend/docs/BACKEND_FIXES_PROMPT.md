# Backend fixes requested by the admin web console (Laravel API)

You are working in the Laravel backend (this folder). The admin web console lives in ../admin-web (added as an extra directory). Read ../admin-web/docs/backend_requests.md in full: it lists every contract problem the web developer found (items #1 onwards), with details. Fix them here. You may READ ../admin-web but you must NOT modify it, with ONE exception: when you are done, copy the regenerated docs/openapi.json to ../admin-web/docs/openapi.json (that single file only).

Work autonomously; I won't run commands by hand. You are authorized to use the LOCAL dev environment: run the test suite (it uses its own test database), `php artisan migrate:fresh --seed` on my local dev database if a schema or seeder change needs it, and start a temporary server on port 8002 if you need one (stop it afterwards; my own server runs on :8000, don't touch it). Commit locally at the end; never push. Don't commit when any test fails or warns.

## Rules
- Changes must be ADDITIVE for existing clients (the web console, and the Flutter apps later): don't remove or rename a field, don't change an existing success status code, and don't change an existing error `code` that clients already switch on. You may add new fields, new specific error codes (where today a generic code is used), and Arabic messages.
- Every change gets tests. Keep the full suite and the opt-in concurrency tests green, run `composer audit`, and regenerate docs/openapi.json (`php artisan api:spec`); docs/tools/check_openapi.py must pass for every route. Update docs/FLUTTER_NOTES.md where behavior changes.

## What to fix (verify each item against backend_requests.md and the code; if an item doesn't hold, say so)
1. **Typed OpenAPI schemas.** Add proper request and response schemas (and examples where useful) for: `/admin/me` (the current schema is wrong), the three login answer shapes (token, MFA challenge, MFA-setup-restricted token), universities and their journey, courses and tasks, card tiers, offices and finance (balance, overdue, credit_owed, ledger, payments, adjustments), batches (all batch routes), card lookup, verifications, students, patients and reports, activation attempts, fraud alerts, panel users, nav badges and the dashboard. `overdue_offices` must be typed as a number (it is a number in the response).
2. **A missing `Accept: application/json` header must never produce an HTML page or a 500 with a stack trace.** All `api/*` routes render JSON errors (force JSON for the api prefix), and no response ever contains a stack trace, SQL or file paths when APP_DEBUG=false. Test both.
3. **Admin error messages and codes.** Find the admin-side business errors that today return a generic code and an English message and give them specific stable codes and Arabic messages in lang/ar, keeping the HTTP statuses. Document the codes in openapi.
4. **Boolean query parameters:** `?success=true` currently gives a 422 because of Laravel's boolean rule; accept true/false/1/0 (and also `credit_owed`, `overdue`, etc. wherever the same issue exists). Test it.
5. **University journey:** include the total activations count (additive field) so the client doesn't have to sum it from the batches.
6. **Course academic year** can't be changed after creation: allow changing it only while no subscription uses the course, otherwise 409 with a specific code. Audit the change.
7. **Verification detail:** say whether the document is an image or a PDF (for example `document_kind`: image|pdf), and the media type if easy; additive.
8. **Fraud alerts:** return structured fields in addition to the English details text: the student (id and name) and the device id when known, and a stable `type`; let the client render Arabic text from them (also provide an Arabic default text if you prefer). Additive.
9. **Seeder:** it creates activation attempts with failure codes that the real services never produce; align the local seed data with the real codes (see config/activation.php and the activation result class). Local seed only.
10. **Device platform** (optional): if it is cheap, accept an optional `platform` (android|ios) from the app activation request and store it on activation_attempts, exposed in the activation log; skip it if it needs a risky change.
11. Anything else in backend_requests.md that is a clear backend bug; list items you intentionally skip and why.

## Report
For each backend_requests.md item: fixed, skipped (with reason) or not reproducible; the behavior changes the web console and the future mobile app must adopt (new fields, new error codes); test results; schema or seeder changes and whether I must reseed; and a note that docs/openapi.json was copied to ../admin-web/docs/.
