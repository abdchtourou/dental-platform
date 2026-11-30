# Silah Dental Platform / وِصال

This monorepo contains the Silah dental platform and its WISAL mobile app:

| Directory | Project | Technology |
|---|---|---|
| `backend/` | API and business services | Laravel / PHP |
| `admin-web/` | Administration dashboard | Vue 3 / TypeScript / Vite |
| `mobile/` | Student and patient mobile app | Flutter / Dart, pinned with FVM |

## Local setup

- **Backend:** `cd backend && composer install`. Copy `.env.example` to `.env` or edit the included public-safe local template. Generate a local `APP_KEY`, set a private `CARD_HASH_KEY`, database credentials and mail credentials outside Git. Run database migrations only against a database you intend to change. Consult `backend/README.md` for backend setup.
- **Admin web:** `cd admin-web && npm ci`. Copy `.env.example` to `.env.local`, configure the local API URL, then use `npm run dev`. See `admin-web/README.md`.
- **Mobile:** `cd mobile && fvm flutter pub get`. The project pins Flutter in `.fvmrc`. For an Android emulator with a local API, the owner can use `fvm flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000/api/`; iOS simulator uses `http://127.0.0.1:8000/api/`. Release requires an explicit HTTPS API URL. See `mobile/AGENTS.md` and `mobile/docs/networking.md`.

Never commit real environment values, uploaded patient documents, signing keys or runtime databases. `backend/.env` here is a **sanitized template** with sensitive fields blank; create real private values locally. Existing project-specific ignore rules also apply.

## Current status

The backend and admin dashboard are imported from their current local source snapshots, including uncommitted source work. The Flutter app completed M0-D implementation and automated verification (66 passing tests, zero analyzer issues in the original working tree); owner manual verification remains pending. M0-E has not started in this import. Historical reports remain under `mobile/docs/reports/`.

Design PNG screenshots were omitted from this public upload to reduce its size. The original local project directories retain them; runtime app icons and fonts remain in this repository. Visual work needs those original screenshots or a separate approved transfer.
