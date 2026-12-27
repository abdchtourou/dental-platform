# سين · App Web

The student and patient website, for the Laravel API in `../backend`. Vue 3 + TypeScript, Arabic and
right-to-left, designed for phones first and adapted to desktop. Theme and base components come from
`../admin-web`.

## Run it

Node >= 22.18 and the backend on `http://127.0.0.1:8000`.

```sh
npm install
npm run dev        # http://localhost:5175  (/api is proxied to :8000)
```

To open it on a phone on the same Wi-Fi: `npm run dev -- --host`, then the Network address it prints.
Cards are opened by typing their code; scanning with the camera is postponed (launch design).

| Command             | What it does                                                         |
| ------------------- | -------------------------------------------------------------------- |
| `npm run check`     | Type check, lint, format check, unit tests, build                    |
| `npm run api:types` | Regenerate `src/api/schema.d.ts` from `../backend/docs/openapi.json` |

## How it is organised

- **One app, two roles.** Pages live under `/student/...` and `/patient/...`; `meta.role` on a route
  says who may open it. One session (role + token) exists at a time, and `src/api/client.ts` never
  sends a token to the other role's API.
- **Layout.** Bottom tabs on phones, sidebar from 860 px (`md:`). Menus are in `src/app/navigation.ts`.
- **Strings** in `src/i18n/ar.ts`, **colors** only in `src/styles/tokens.css` (a test enforces it).

## Add a page

1. Put its API calls in `src/api/`, and its strings in `src/i18n/ar.ts`.
2. Create the view under `src/views/student/` or `src/views/patient/`.
3. In `src/router/index.ts`, add a route with `meta.role`.
