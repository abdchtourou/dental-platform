# Deployment

The admin console is a static single-page app: `npm run build` produces `dist/` (HTML, JS, CSS, fonts, the logo).
Any static web server or CDN can serve it. It talks to the Laravel API (`../backend`) over HTTPS with a
bearer token; there are no cookies and no server-side rendering.

## 1. Build

```sh
npm ci                                   # exact versions from package-lock.json
VITE_API_BASE_URL=https://api.example.org/api npm run build
```

| Variable | When | Meaning |
|---|---|---|
| `VITE_API_BASE_URL` | build time (baked into the JS) | API base URL as the browser sees it. Default `/api`: same origin, the web server forwards `/api` to Laravel. Use a full URL (`https://api.example.org/api`) when the API lives on another origin |
| `VITE_DEV_API_PROXY_TARGET` | dev / preview only | Where `npm run dev` / `npm run preview` forward `/api` (default `http://127.0.0.1:8000`) |

`VITE_*` values end up in public JavaScript: never put a secret in them. `.env*` files are not committed
(`.env.example` documents them). Build once per environment, or use the same-origin default `/api`, which needs
no rebuild.

## 2. Serve

- **SPA fallback:** every path that is not a file must return `index.html` (the router handles `/batches/12`,
  `/students/4` …). Static files under `/assets/` are content-hashed: cache them for a year
  (`Cache-Control: public, max-age=31536000, immutable`). `index.html` and `/theme-init.js` must not be cached
  (`no-cache`), so a new release is picked up immediately.
- **HTTPS only:** redirect `http://` to `https://`; send HSTS (below).

Example (nginx), with the API on the same origin:

```nginx
server {
  listen 443 ssl http2;
  server_name admin.example.org;
  root /srv/admin-web/dist;

  # Security headers (see section 4)
  add_header Content-Security-Policy "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data: https://api.example.org; font-src 'self'; connect-src 'self' https://api.example.org; frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'" always;
  add_header Strict-Transport-Security "max-age=63072000; includeSubDomains" always;
  add_header X-Content-Type-Options "nosniff" always;
  add_header Referrer-Policy "no-referrer" always;
  add_header X-Frame-Options "DENY" always;
  add_header Permissions-Policy "camera=(), microphone=(), geolocation=()" always;

  location /assets/ { add_header Cache-Control "public, max-age=31536000, immutable" always; try_files $uri =404; }
  location = /index.html { add_header Cache-Control "no-cache" always; }
  location = /theme-init.js { add_header Cache-Control "no-cache" always; }
  location / { try_files $uri /index.html; }
}
server { listen 80; server_name admin.example.org; return 301 https://$host$request_uri; }
```

(nginx drops `add_header` from a parent block when a `location` adds its own: repeat the security headers in
those locations, or put them in an `include` file.)

## 3. API origin and CORS

Two set-ups:

1. **Same origin (recommended):** the panel at `https://admin.example.org`, the web server proxies
   `https://admin.example.org/api/` to Laravel. Build with the default `VITE_API_BASE_URL=/api`. No CORS needed;
   `connect-src 'self'` is enough. Signed links (verification documents, CSV export, task photos) use the
   backend's `APP_URL`: if that is a different host, add it to `img-src`.
2. **Separate API origin:** the panel at `https://admin.example.org`, the API at `https://api.example.org`. Build
   with `VITE_API_BASE_URL=https://api.example.org/api`, and on the backend set
   `CORS_ALLOWED_ORIGINS=https://admin.example.org` (exact scheme + host + port, comma-separated if several;
   never `*`). The backend allows `Authorization`, `Content-Type`, `Accept`, `Idempotency-Key` and exposes
   `Retry-After` (config/cors.php); credentials are off (bearer tokens, no cookies).

If `CORS_ALLOWED_ORIGINS` doesn't match the panel's origin exactly, every call fails in the browser with a CORS
error and the panel shows «تعذّر الاتصال بالخادم».

## 4. Content-Security-Policy and security headers

Recommended policy (replace `https://api.example.org` by the API / `APP_URL` origin, or drop it for same-origin):

| Directive | Value | Why |
|---|---|---|
| `default-src` | `'self'` | Everything else only from the panel |
| `script-src` | `'self'` | The app and `theme-init.js` are files: no inline script, no `eval` |
| `style-src` | `'self'` | Built CSS only. (Vue sets `style=` attributes for widths and the logo mask, which `style-src` does not block; no `<style>` tags are injected in production) |
| `img-src` | `'self' data: https://api.example.org` | Logo; the card QR is a `data:` image; verification documents and task photos come from the API origin |
| `font-src` | `'self'` | Tajawal and IBM Plex Mono are bundled (no Google Fonts) |
| `connect-src` | `'self' https://api.example.org` | API calls |
| `frame-ancestors` | `'none'` | No embedding (clickjacking); also send `X-Frame-Options: DENY` for old browsers |
| `base-uri`, `form-action` | `'self'` | |
| `object-src` | `'none'` | |

The CSV export and the PDF documents are opened as top-level navigations (new tab / download), which the CSP does
not restrict. Also send:

- `Strict-Transport-Security: max-age=63072000; includeSubDomains` (HTTPS only, after HTTPS works everywhere)
- `X-Content-Type-Options: nosniff`
- `Referrer-Policy: no-referrer` (the page also sets `<meta name="referrer" content="no-referrer">`, so signed
  links never leak in a `Referer`)
- `Permissions-Policy: camera=(), microphone=(), geolocation=()`

Test the policy first with `Content-Security-Policy-Report-Only` and the browser console.

## 5. Backend settings that must be on in production

In the API's `.env` (see `../backend/.env.example`):

| Setting | Value | Why |
|---|---|---|
| `APP_ENV` / `APP_DEBUG` | `production` / `false` | No stack traces |
| `APP_URL` | `https://api.example.org` (the public API origin) | Signed links (documents, CSV export) and task-photo URLs are built from it |
| `ADMIN_MFA_ENFORCED` | `true` | Two-step sign-in for every panel user (docs/mfa.md); the panel handles setup on first login |
| `FORCE_HTTPS` | `true` | Plain HTTP requests are refused (403 `https_required`) |
| `TRUSTED_PROXIES` | the load balancer / proxy addresses | So Laravel sees the real client IP (login throttling, audit log) and the HTTPS scheme behind the proxy |
| `CORS_ALLOWED_ORIGINS` | the panel origin (separate-origin set-up only) | Section 3 |
| queue worker | running | Batch card generation is a queued job |
| `php artisan storage:link` | done | Task photos are served from `/storage/task-images` |

## 6. Release checklist

1. `npm ci && npm run check` (type check, lint, format, unit tests, build) and the e2e suite on the scratch database.
2. `npm audit --omit=dev` shows no production vulnerability.
3. Build with the production `VITE_API_BASE_URL`; upload `dist/` atomically (assets first, then `index.html`).
4. Check: sign in with MFA, open a verification document, export a CSV, the dark theme, no console errors,
   the security headers (e.g. securityheaders.com).
