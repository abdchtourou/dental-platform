# WISAL development workflow

Work on **one explicitly approved stage or substage** at a time. M0-D is the latest completed stage; M0-E requires separate approval.

## Before each stage

1. Read `MOBILE_APPS_PROMPT.md`, this file, the latest `docs/phase_status.md`, `docs/assumptions.md`, and the previous stage report.
2. Inspect the relevant Laravel routes, validation, services, tests, and current `docs/openapi.json`. Laravel is read-only unless a separate backend task explicitly authorizes changes.
3. Review approved design references. Set a per-stage Figma MCP call budget by explicit approval; do not assume earlier authorization carries into a new stage.
4. Identify blockers, missing designs, and backend gaps before coding.

## During an implementation stage

- Implement only the approved scope; preserve existing user files and functionality.
- Follow `docs/architecture_plan.md` and the security and quality rules in `MOBILE_APPS_PROMPT.md`, subject to the latest explicit user instruction.
- Keep student and patient routes, credentials, dependencies, and caches isolated. Do not use admin APIs or hardcoded production data as workarounds.
- Record backend gaps in `docs/backend_requests.md`, design questions in `docs/design_questions.md`, and other assumptions in `docs/assumptions.md`.
- Run relevant checks, review all changes, and report actual results. Never claim an unrun test passed.

## After each stage

1. Update `docs/phase_status.md`, issue and assumption documents.
2. Create an independent Arabic report under `docs/reports/` that lists changed files, tests and commands, unresolved problems, and explains architectural concepts for a developer familiar with Cubit and Dio.
3. Include a section titled **Manual Testing Checklist** in every Arabic stage report. For each relevant manual test, state what the owner opens, required setup, exact actions, expected result, edge cases, and whether a screenshot or error log is needed. Label automated tests as executed by Codex, manual tests as performed by the owner, and backend runtime tests as requiring separate authorization. Never claim manual tests passed before the owner reports results.
4. Track implementation status and owner manual verification status separately in `docs/phase_status.md`. Pending manual verification alone does not make otherwise successful implementation PARTIAL.
5. Stop and await explicit approval. Never begin the next stage automatically.

M0-A was audit-only; M0-B established the app foundation; M0-C established networking and storage boundaries; M0-D establishes session, role isolation, DI scopes and routing. Laravel remains read-only unless a separate backend task authorizes changes. No Figma MCP calls without explicit stage authorization. The owner performs device and simulator testing.

## Permanent testing ownership — overrides conflicting MOBILE_APPS_PROMPT.md requirements

- Codex implements only the approved stage; writes and runs relevant automated unit, widget, Bloc, architecture, and contract tests; runs `fvm flutter analyze`, `fvm flutter test`, `fvm dart format`, and relevant contract/architecture checks; fixes failures within scope; documents backend and implementation issues; and produces a report after every stage.
- Unless **explicitly authorized for that action**, Codex must not launch Android emulators or iOS simulators, run `flutter run`, run device integration tests, install applications on devices, use `adb` or `simctl`, initiate native application builds, capture emulator screenshots, or stop or modify running emulators.
- The owner performs manual tests on Android emulators, iOS simulators, and physical devices. Codex supplies only the stage-relevant **Manual Testing Checklist**; screenshots and error logs are requested from the owner only when needed for a specific check.
- Backend runtime testing requires separate authorization. Local fake adapters and automated tests do not count as backend runtime verification.

## M0-C network boundary

- Use an explicit `API_BASE_URL` ending in `/api/`. Endpoints are relative and omit `/api`. Release must use an explicitly configured HTTPS host.
- Only the exact public mobile routes listed in `docs/networking.md` may be sent without an authenticated policy. M0-D `RoleGuard` authorizes protected requests by exact method/path and matching validated role; restoration credentials authorize only the matching `/me` request. Never attach a stored token to an arbitrary request.
- Never use unrestricted Dio logging. Log safe metadata only in debug; never include request/response bodies, credentials, medical data, names, phone numbers, or secret query parameters.
- Keep transport exceptions inside Data. Domain/use cases receive pure Dart `Failure` values through `Either`. Retry only safe transient GET requests under the documented cap.
- Account cleanup deletes only account keys; keep installation identity separate. Do not use secure-storage `deleteAll`.

## M0-D session boundary

- Keep `SessionIdentity` and Bloc states token-free. Authentication handoff may pass a token into the session operation, never into UI state or logs.
- On logout, role switch or current protected 401, invalidate the old generation, cancel its requests, await account scope disposal and attempt local credential deletion. A failed deletion blocks restoration in the same process until cleanup succeeds; report the failure explicitly.
- Do not open authenticated routes or scopes until the correct role-specific `/me` succeeds. Transient network errors preserve the stored record for retry; 403 and 429 never imply expiration.
- New account-specific caches and subscriptions belong inside the role scope and must register disposal. No such feature caches exist in M0-D. Do not expose logout-all in UI.

## Student-first delivery

- M1–M4 prioritize completion of all student features. Begin patient implementation only after approval of the student feature review; shared foundations must support both roles.
- Missing patient screenshots do not block student development. Use local exported student screenshots as the primary visual references. Figma MCP remains disabled unless explicitly authorized for a later stage.
- Resolve backend issues before implementing the feature that needs them. Do not silently invent API contracts.

## FVM (M0-A revision, 2026-11-30)

- Run **all authorized Flutter and Dart commands through the project's pinned FVM SDK**: `fvm flutter pub get`, `fvm flutter analyze`, `fvm flutter test`, `fvm dart format`, `fvm dart run`, and `fvm dart run build_runner build`. `fvm flutter run` and native build commands require separate explicit authorization under the testing policy above. Future `tool/check.sh` and development scripts must also call `fvm`, not bare `flutter` or `dart`.
- Before a stage invokes FVM proxies, verify `.fvmrc`, `.fvm/flutter_sdk`, and the resolved Flutter/Dart versions. If the project version is missing or cannot resolve, stop the dependent command and record the blocker. **Never silently fall back to global Flutter or Dart.**
- M0-B pinned Flutter 3.41.5 in `.fvmrc`, ignores machine-local `.fvm/`, and sets Cursor `dart.flutterSdkPath` to `.fvm/flutter_sdk`. Keep `.fvmrc` and IDE settings in the future M0-F commit; never use global Flutter/Dart as fallback.
