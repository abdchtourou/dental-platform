# F6: every page in light and dark

Taken with `SCRATCH=1 node scripts/screenshots-f6.mjs` against the scratch e2e backend at 1440 px. Each page is
captured twice: `light-<page>.png` and `dark-<page>.png` (the browser's colour scheme set accordingly; the app
follows it on a first visit). Everything shown is test data created through the real APIs (test universities,
offices, students «سلمى الأحمد» / «كريم الخطيب», the seed's English-named patients). The «documents» and the task
photo are synthetic gradients, not documents or photos of anyone.

**There are no dark frames in Figma.** The light screenshots compare with the frames as in F1–F5; the dark ones
can only be checked against the PRD's dark tokens and the derived values (docs/design_tokens.md, design questions
#98–#103).

| Page | Files | Notes |
|---|---|---|
| Sign-in, MFA step | `*-login`, `*-login-mfa` | Logo painted with `--logo-ink` (dark: light blue) |
| Home | `*-home` | One «يحتاج إجراء» row per report (frame 01), counted rows for verifications and alerts with the API's Arabic label; journey with per-step counts |
| Universities, a university's 4 tabs | `*-universities`, `*-university-{courses,tiers,batches,settings}` | |
| Batches, drawer, wizard | `*-batches`, `*-batch-drawer`, `*-wizard` | Done stages: dark ✓ on green in dark (`--text-on-success`) |
| Card lookup | `*-card-lookup` | The card preview stays print-white in both themes (QR readable) |
| Offices | `*-offices` | Statement with the overdue threshold when overdue |
| Verifications, a request | `*-verifications`, `*-verification-review` | `document.kind` = image → shown inline |
| Students, profile | `*-students` | «منشور · المهام: ١», «Android · id», the new «المهام والصور» section with the photo |
| Photo removal | `*-confirm-remove-photo` | Danger confirmation with the photo and the required reason |
| Patients, report | `*-patients`, `*-report-drawer` | «مقبول · <student>» in the last-booking column |
| Activation log | `*-activation-log` | Fraud alert text in Arabic with student / device / card links; «Android · …» devices |
| Panel users, account | `*-admins`, `*-account` | |
| Form errors | `*-modal-errors` | Red borders and messages under the fields |
| 403, 404 | `*-forbidden`, `*-not-found` | |

## What was derived for dark (not in the PRD)

Mist and mist-2 surfaces, the neutral surface, the three status surfaces, secondary / muted / placeholder text,
lines and control borders, backdrop and shadows, the selection color, the logo ink, and the text color on colored
fills. The PRD brand `#4f82ad` is kept for rings; fills use `#4979a1` and brand text `#739cbf` to pass AA (#100).

## Light-theme changes since F5 (visible on close inspection)

Muted text, success / warning / error and the badge accent are a little darker than in Figma so every text passes
AA (#98); the focus ring is a darker teal. Everything else matches the F1–F5 comparisons.
