# Performance (F6)

Measured with `vite build` (Vite 8, production mode) on 2026-11-29. Sizes are minified; «gzip» is what travels
over the network.

## What a first visit downloads

| Asset | Size | gzip | Notes |
|---|---|---|---|
| `index-*.js` (entry) | 297 KB | **102 KB** | Vue runtime, vue-router, Pinia, TanStack Query, vue-i18n, the API client, the shell (sidebar, toasts), the Arabic strings |
| `index-*.css` | 39 KB | 8.4 KB | Tailwind utilities actually used + tokens (both themes) |
| the current page's chunk | 5–31 KB | 2–9 KB | e.g. Home 13 KB (4.4 KB gzip) |
| fonts | ≈ 9–15 KB each (woff2) | — | Tajawal Arabic + Latin, 4 weights; IBM Plex Mono 3 weights; only the faces a page uses are fetched |
| logo | 40 KB | — | PNG used as a CSS mask (one file for both themes) |

## Route lazy-loading

Every page is a lazy route (`component: () => import(...)` in `src/router/index.ts`), so each page's code is a
separate chunk fetched on first navigation. Shared pieces become their own chunks and are cached once:
`SelectInput` (Reka Select + floating positioning, 53 KB / 17.7 KB gzip), `Teleport` (Reka dialog layer,
22.8 KB / 8.4 KB), `browser` (the QR generator, 24 KB / 9.1 KB, only on pages that draw a card preview). The dev
component gallery (`/_ui`) is not in production builds.

Largest page chunks: university page 31 KB (8.7 KB gzip), students 27 KB (8.1), batches 27 KB (7.8),
offices 22 KB (7.0). The whole `dist/` is 1.2 MB, of which JavaScript is 824 KB across 59 chunks; a user only
downloads the pages they open.

## Fixes in F6

- **Compile-time flags** in `vite.config.ts`: Vue's Options API and production devtools hooks, and vue-i18n's
  legacy API and devtools, are compiled out (`__VUE_OPTIONS_API__: false`, `__VUE_I18N_LEGACY_API__: false`, …).
  Entry chunk 308.5 → 296.7 KB (105.8 → 102.1 KB gzip). The app uses only the Composition API.
- **No duplicates:** each library appears in exactly one chunk (checked with a source-map breakdown of the entry
  chunk); the icon set is tree-shaken to the icons used (≈ 7 KB).
- **No console warnings or errors** on any page, in either theme (asserted by `e2e/f6-a11y.spec.ts`).

## Considered, not done

- **Pre-compiling the i18n messages** (`@intlify/unplugin-vue-i18n`) would drop vue-i18n's message compiler from
  the entry (≈ 7 KB gzip). It needs one more build plugin; left as an option.
- The entry still carries all Arabic strings (≈ 43 KB source, ≈ 10 KB gzip). Splitting them per page isn't worth
  the complexity for one locale.
- Server data is cached by TanStack Query; lists keep the previous page while the next loads; only the nav
  badges poll (every 60 s).
