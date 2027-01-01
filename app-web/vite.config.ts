import { readFileSync } from 'node:fs'
import { fileURLToPath, URL } from 'node:url'

import { defineConfig, loadEnv } from 'vite'
import vue from '@vitejs/plugin-vue'
import tailwindcss from '@tailwindcss/vite'
import svgLoader from 'vite-svg-loader'

// https://vite.dev/config/
export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), '')
  // The dev server forwards /api to the Laravel backend, so the browser only ever talks to one
  // origin and no CORS setup is needed in development.
  const apiTarget = env.VITE_DEV_API_PROXY_TARGET || 'http://127.0.0.1:8000'

  // `npm run dev:phone`: a phone's browser gives the camera to https pages only. The certificate is
  // made on this computer by scripts/phone-cert.mjs and never committed.
  const phone = mode === 'phone'
  const cert = (name: string) => readFileSync(new URL(`./.cert/${name}.pem`, import.meta.url))

  return {
    plugins: [
      vue(),
      tailwindcss(),
      // Figma SVGs are imported as Vue components (`?component`); since F6 they paint with
      // currentColor so both themes recolor them. svgo stays off to keep the exported geometry.
      svgLoader({ defaultImport: 'url', svgo: false }),
    ],
    // Compile-time feature flags (smaller bundle, F6 performance pass): the app uses only the
    // Composition API and vue-i18n's composition mode; no devtools hooks in production builds.
    define: {
      __VUE_OPTIONS_API__: 'false',
      __VUE_PROD_DEVTOOLS__: 'false',
      __VUE_PROD_HYDRATION_MISMATCH_DETAILS__: 'false',
      __VUE_I18N_FULL_INSTALL__: 'true',
      __VUE_I18N_LEGACY_API__: 'false',
      __INTLIFY_PROD_DEVTOOLS__: 'false',
    },
    resolve: {
      alias: {
        '@': fileURLToPath(new URL('./src', import.meta.url)),
      },
    },
    server: {
      port: phone ? 5176 : 5175,
      strictPort: true,
      host: phone ? true : undefined,
      https: phone ? { key: cert('key'), cert: cert('cert') } : undefined,
      proxy: {
        '/api': { target: apiTarget, changeOrigin: true },
        // Task photos, when the backend runs with APP_URL=/ and so gives them without a host.
        '/storage': { target: apiTarget, changeOrigin: true },
      },
    },
    preview: {
      port: 4175,
      strictPort: true,
      proxy: {
        '/api': { target: apiTarget, changeOrigin: true },
      },
    },
  }
})
